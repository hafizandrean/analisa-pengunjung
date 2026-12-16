import json
import sys
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse, parse_qs

import requests

from vision.stream_server import VideoStreamServer, GLOBAL_FRAME_BUFFER
from vision.worker_php import (
    derive_config_api_url,
    fetch_camera_config_from_api,
    is_sample_video_source,
    main as worker_php_main,
)


def test_derive_config_api_url():
    assert derive_config_api_url("https://host.id/api/events.php") == "https://host.id/api/cv_config.php"
    assert derive_config_api_url("http://127.0.0.1:8000/api/v1/events") == "http://127.0.0.1:8000/api/v1/cv_config.php"
    assert derive_config_api_url("https://host.id/api/events.php", "https://host.id/custom.php") == "https://host.id/custom.php"


def test_is_sample_video_source():
    assert is_sample_video_source("samples/video_sample.mp4") is True
    assert is_sample_video_source(r"samples\video_sample.mp4") is True
    assert is_sample_video_source("rtsp://admin:pass@192.168.1.100:554/Streaming/Channels/101") is False
    assert is_sample_video_source(0) is False


def test_fetch_camera_config_sends_x_api_key_and_reads_mysql_payload():
    captured = {}

    class Handler(BaseHTTPRequestHandler):
        def log_message(self, fmt, *args):
            return

        def do_GET(self):
            parsed = urlparse(self.path)
            qs = parse_qs(parsed.query)
            captured["api_key"] = self.headers.get("X-API-Key", "")
            captured["camera_id"] = qs.get("camera_id", [""])[0]
            payload = {
                "ok": True,
                "source_uri": "rtsp://admin:pw@192.168.1.50:554/stream1",
                "line_coords": {"x1": 100, "y1": 380, "x2": 1100, "y2": 380, "direction_in": "down", "offset": 35},
                "camera": {"id": "cam-1", "name": "Pintu Utama", "source_uri": "rtsp://admin:pw@192.168.1.50:554/stream1"},
            }
            body = json.dumps(payload).encode("utf-8")
            self.send_response(200)
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(body)))
            self.end_headers()
            self.wfile.write(body)

    server = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    try:
        url = f"http://127.0.0.1:{server.server_port}/api/cv_config.php"
        data = fetch_camera_config_from_api(url, "cam-1", "my-secret-key", retries=1)
        assert data is not None
        assert captured["api_key"] == "my-secret-key"
        assert captured["camera_id"] == "cam-1"
        assert data["source_uri"] == "rtsp://admin:pw@192.168.1.50:554/stream1"
        assert data["line_coords"]["y1"] == 380
    finally:
        server.shutdown()
        server.server_close()


def test_worker_php_rejects_sample_video_in_production(monkeypatch):
    class Handler(BaseHTTPRequestHandler):
        def log_message(self, fmt, *args):
            return

        def do_GET(self):
            body = json.dumps({
                "ok": True,
                "source_uri": "samples/video_sample.mp4",
                "line_coords": {"x1": 120, "y1": 380, "x2": 1160, "y2": 380, "direction_in": "down", "offset": 35},
                "camera": {"id": "cam-1", "name": "Cam 1"},
            }).encode("utf-8")
            self.send_response(200)
            self.send_header("Content-Type", "application/json")
            self.end_headers()
            self.wfile.write(body)

    server = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    try:
        api_url = f"http://127.0.0.1:{server.server_port}/api/events.php"
        monkeypatch.setattr(
            sys,
            "argv",
            ["worker_php.py", "--camera-id", "cam-1", "--api", api_url, "--api-key", "k1", "--prod"],
        )
        rc = worker_php_main()
        assert rc == 1
    finally:
        server.shutdown()
        server.server_close()


def test_stream_server_pause_and_resume_endpoints():
    GLOBAL_FRAME_BUFFER.set_paused(False)
    srv = VideoStreamServer(host="127.0.0.1", port=0)
    srv.start()
    port = srv.server.server_port
    try:
        r_pause = requests.get(f"http://127.0.0.1:{port}/pause", timeout=2)
        assert r_pause.status_code == 200
        assert r_pause.json()["paused"] is True

        r_status = requests.get(f"http://127.0.0.1:{port}/status", timeout=2)
        assert r_status.status_code == 200
        assert r_status.json()["paused"] is True
        assert r_status.json()["worker_online"] is True
        assert r_status.json()["is_active"] is False

        r_resume = requests.get(f"http://127.0.0.1:{port}/resume", timeout=2)
        assert r_resume.status_code == 200
        assert r_resume.json()["paused"] is False
    finally:
        GLOBAL_FRAME_BUFFER.set_paused(False)
        srv.stop()
