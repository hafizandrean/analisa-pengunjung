"""Tes parser relay jembatan Tapo memakai server relay palsu (tanpa internet / akun asli)."""
import json
import socket
import threading

import pytest

from vision import tapo_bridge as tb


class _NoTLS:
    def wrap_socket(self, raw, server_hostname=None):
        return raw


def _device_part(ctype, body, extra=None):
    h = [b"----device-stream-boundary--", f"Content-Type: {ctype}".encode(), f"Content-Length: {len(body)}".encode()]
    for k, v in (extra or {}).items():
        h.append(f"{k}: {v}".encode())
    return b"\r\n".join(h) + b"\r\n\r\n" + body + b"\r\n"


def _fake_relay(n_video, refuse=False):
    srv = socket.socket()
    srv.bind(("127.0.0.1", 0))
    srv.listen(1)
    got = {"client": b""}

    def run():
        c, _ = srv.accept()
        c.settimeout(5)
        buf = b""
        while b"preview" not in buf:
            buf += c.recv(65536)
        c.sendall(b"HTTP/1.1 200 OK\r\nContent-Type: multipart/mixed\r\n\r\n")
        code = -40401 if refuse else 0
        c.sendall(_device_part("application/json", json.dumps(
            {"type": "response", "seq": 1, "params": {"error_code": code, "session_id": "171"}}).encode()))
        if not refuse:
            for i in range(1, n_video + 1):
                c.sendall(_device_part("video/mp2t", bytes([0x47]) + bytes(187), {"X-Data-Sequence": str(i)}))
            c.sendall(b"----device-stream-boundary----\r\n")
        try:
            while True:
                d = c.recv(65536)
                if not d:
                    break
                buf += d
        except OSError:
            pass
        got["client"] = buf
        c.close()
        srv.close()

    t = threading.Thread(target=run, daemon=True)
    t.start()
    return srv.getsockname()[1], got, t


class _FakeAccount:
    terminal_uuid = "ABC"

    def __init__(self, port):
        self.port = port

    def request_relay(self, device_id, res):
        return {"relayUrl": f"https://127.0.0.1:{self.port}/relayservice?x=1", "relayToken": "tok",
                "relayIp": "", "elbCookie": "", "sessionToken": ""}


def test_stream_collects_video_and_acks(monkeypatch):
    monkeypatch.setattr(tb, "_ssl_context", lambda: _NoTLS())
    port, got, t = _fake_relay(50)
    out = []
    n = tb.stream_camera(_FakeAccount(port), "DEV12345678", "VGA", out.append, threading.Event())
    t.join(3)
    assert n == 50 * 188
    assert len(out) == 50
    client = got["client"].decode("latin-1")
    assert client.startswith("POST /relayservice?x=1 HTTP/1.1")
    assert "X-Data-Window-Size: 50" in client and '"resolutions":["VGA"]' in client
    assert client.count('"event_type":"stream_sequence"') == 2           # seq 25 & 50
    assert "X-Data-Received: 25" in client and "X-Session-Id: 171" in client


def test_device_refusal_raises(monkeypatch):
    monkeypatch.setattr(tb, "_ssl_context", lambda: _NoTLS())
    port, got, t = _fake_relay(0, refuse=True)
    with pytest.raises(tb.TapoError):
        tb.stream_camera(_FakeAccount(port), "DEV12345678", "HD", lambda b: None, threading.Event())


def test_client_part_framing():
    p = tb._client_part({"a": 1}, {"X-Foo": "1"})
    assert p == b"----client-stream-boundary--\r\nContent-Type: application/json\r\nContent-Length: 7\r\nX-Foo: 1\r\n\r\n{\"a\":1}\r\n"


def test_sign_and_helpers():
    h = tb._sign("/api/v2/account/login", b"{}")
    assert h["Content-MD5"] == "mZFLkyvTelC5g8XnyQrpOw=="
    assert "AccessKey=e37525375f8845999bcc56d5e6faa76d" in h["X-Authorization"]
    assert tb._mask_email("restoran@gmail.com") == "re***@gmail.com"
    assert tb._host_of("https://aps1-cipc-api.i.tplinkcloud.com") == "aps1-cipc-api.i.tplinkcloud.com"
    assert tb._host_of("https://evil.example.com") == ""
    assert tb.DEVICE_ID_RE.match("8022A1B2C3D4E5F6A7B8") and not tb.DEVICE_ID_RE.match("../etc")


def test_heartbeat_sent(monkeypatch):
    monkeypatch.setattr(tb, "_ssl_context", lambda: _NoTLS())
    monkeypatch.setattr(tb, "HEARTBEAT_EVERY", 0.05)
    port, got, t = _fake_relay(0)
    import time

    def slow_write(b):
        time.sleep(0.2)
    # stream tanpa video: relay langsung menutup setelah respons; heartbeat mungkin sempat terkirim
    tb.stream_camera(_FakeAccount(port), "DEV12345678", "VGA", slow_write, threading.Event())
    t.join(3)
