import json
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

from vision.event_dispatcher import BackendEventDispatcher


class _MockApiState:
    def __init__(self):
        self.lock = threading.Lock()
        self.status_sequence = []
        self.default_status = 201
        self.received = []

    def next_status(self):
        with self.lock:
            if self.status_sequence:
                return self.status_sequence.pop(0)
            return self.default_status


def _start_mock_server(state: _MockApiState):
    class Handler(BaseHTTPRequestHandler):
        def log_message(self, fmt, *args):
            return

        def do_POST(self):
            length = int(self.headers.get("Content-Length", "0"))
            raw = self.rfile.read(length).decode("utf-8") if length else "{}"
            body = json.loads(raw)
            api_key = self.headers.get("X-API-Key", "")
            code = state.next_status()
            with state.lock:
                state.received.append({
                    "api_key": api_key,
                    "body": body,
                    "returned_status": code,
                })
            self.send_response(code)
            self.send_header("Content-Type", "application/json")
            self.end_headers()
            self.wfile.write(json.dumps({"ok": code in (200, 201)}).encode("utf-8"))

    server = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    return server, f"http://127.0.0.1:{server.server_port}/api/events.php"


def test_dispatcher_sends_x_api_key_from_env(monkeypatch, tmp_path):
    monkeypatch.setenv("CV_API_KEY", "secret-env-key")
    state = _MockApiState()
    server, url = _start_mock_server(state)
    spool = tmp_path / "spool.jsonl"

    try:
        disp = BackendEventDispatcher(api_base_url=url, spool_file=str(spool))
        assert disp.dispatch("cam-1", "sess-1", "2026-12-16T10:00:00+00:00", "IN", 1, 7, 0.91)
        disp.stop(wait_completion=True)

        assert disp.delivered_count == 1
        assert len(state.received) == 1
        assert state.received[0]["api_key"] == "secret-env-key"
        assert state.received[0]["body"]["track_id"] == 7
    finally:
        server.shutdown()
        server.server_close()


def test_dispatcher_spools_failed_events_and_replays_before_new(tmp_path):
    state = _MockApiState()
    state.status_sequence = [500, 500, 201, 201, 201]
    server, url = _start_mock_server(state)
    spool = tmp_path / "events_spool.jsonl"

    try:
        disp = BackendEventDispatcher(
            api_base_url=url,
            api_key="k-123",
            spool_file=str(spool),
            retry_cooldown_seconds=0.1,
        )
        # Dua event pertama gagal (HTTP 500) dan masuk spool
        disp.dispatch("cam-1", None, "2026-12-16T10:00:01+00:00", "IN", 1, 1, 0.9)
        disp.dispatch("cam-1", None, "2026-12-16T10:00:02+00:00", "IN", 1, 2, 0.9)

        deadline = time.monotonic() + 3.0
        while disp.get_spool_count() < 2 and time.monotonic() < deadline:
            time.sleep(0.05)

        time.sleep(0.15)  # Lewati cooldown 0.1s
        # Event ketiga memicu replay event #1 & #2 sebelum event #3 dikirim
        disp.dispatch("cam-1", None, "2026-12-16T10:00:03+00:00", "OUT", 1, 3, 0.9)

        deadline = time.monotonic() + 5.0
        while disp.delivered_count < 3 and time.monotonic() < deadline:
            time.sleep(0.05)

        disp.stop(wait_completion=True)

        assert disp.delivered_count == 3
        assert disp.get_spool_count() == 0
        delivered_tracks = [r["body"]["track_id"] for r in state.received if r["returned_status"] == 201]
        assert delivered_tracks == [1, 2, 3]
    finally:
        server.shutdown()
        server.server_close()


def test_dispatcher_spools_when_queue_is_full(tmp_path):
    spool = tmp_path / "full_spool.jsonl"
    # Arahkan ke port mati agar worker tidak langsung mengosongkan queue sebelum penuh
    disp = BackendEventDispatcher(
        api_base_url="http://127.0.0.1:9/api/events.php",
        max_queue_size=1,
        api_key="k-full",
        spool_file=str(spool),
        request_timeout_seconds=0.2,
        retry_cooldown_seconds=60.0,
    )
    try:
        # Kirim banyak event beruntun untuk memicu queue.Full -> harus masuk spool, tidak drop
        results = [
            disp.dispatch("cam-1", None, f"2026-12-16T10:00:0{i}+00:00", "IN", 1, i, 0.85)
            for i in range(1, 6)
        ]
        assert all(results)
    finally:
        disp.stop(wait_completion=False)

    assert disp.get_spool_count() == 5
