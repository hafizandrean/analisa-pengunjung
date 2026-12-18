"""
HTTP MJPEG Video Streaming Server untuk Ayam Bang Jungko
Menyajikan live video feed kamera CCTV beranotasi ke browser (cameras.php & index.php)
secara real-time melalui protokol standar multipart/x-mixed-replace (MJPEG).
"""

import os
import threading
import time
import json
from http.server import ThreadingHTTPServer, BaseHTTPRequestHandler
from typing import Optional
import cv2
import numpy as np


class FrameBuffer:
    """Buffer thread-safe untuk menyimpan frame video JPEG terakhir."""
    def __init__(self):
        self.lock = threading.Lock()
        self.jpeg_bytes: Optional[bytes] = None
        self._paused: bool = False
        self.stats = {
            "status": "idle",
            "camera_id": "",
            "total_in": 0,
            "total_out": 0,
            "fps": 0.0,
            "paused": False,
            "connecting": False,
            "last_error": None,
            "updated_at": 0
        }

    def set_connection_state(
        self,
        camera_id: Optional[str] = None,
        status: Optional[str] = None,
        connecting: Optional[bool] = None,
        last_error: Optional[str] = None,
    ):
        with self.lock:
            if camera_id is not None:
                self.stats["camera_id"] = camera_id
            if status is not None:
                self.stats["status"] = status
            if connecting is not None:
                self.stats["connecting"] = connecting
            self.stats["last_error"] = last_error

    def update(self, frame: np.ndarray, stats: dict = None, quality: int = 70):
        try:
            ret, buf = cv2.imencode('.jpg', frame, [cv2.IMWRITE_JPEG_QUALITY, quality])
            if ret:
                with self.lock:
                    self.jpeg_bytes = buf.tobytes()
                    if stats:
                        self.stats.update(stats)
                    self.stats["paused"] = self._paused
                    self.stats["updated_at"] = time.time()
        except Exception:
            pass

    def get_jpeg(self) -> Optional[bytes]:
        with self.lock:
            if self._paused:
                return None
            return self.jpeg_bytes

    def get_stats(self) -> dict:
        with self.lock:
            data = dict(self.stats)
            data["paused"] = self._paused
            return data

    def set_paused(self, paused: bool):
        with self.lock:
            self._paused = paused
            self.stats["paused"] = paused
            if paused:
                self.jpeg_bytes = None
                self.stats["status"] = "paused"
                self.stats["connecting"] = False
                self.stats["last_error"] = None
                self.stats["fps"] = 0.0
            else:
                self.stats["status"] = "connecting"
                self.stats["connecting"] = True
                self.stats["last_error"] = None

    def is_paused(self) -> bool:
        with self.lock:
            return self._paused

    def reset_counters(self):
        with self.lock:
            self.stats["total_in"] = 0
            self.stats["total_out"] = 0
            self.stats["reset_requested"] = True

    def set_store_status(self, is_open: bool):
        with self.lock:
            self.stats["is_open"] = is_open
            self.stats["manual_store_status"] = "open" if is_open else "closed"
            self.stats["status_override_time"] = time.time()


GLOBAL_FRAME_BUFFER = FrameBuffer()


class StreamHandler(BaseHTTPRequestHandler):
    """Handler HTTP untuk rute streaming video & status."""

    def log_message(self, format, *args):
        return

    def _send_json(self, payload: dict, status_code: int = 200):
        body = json.dumps(payload).encode('utf-8')
        self.send_response(status_code)
        self.send_header('Access-Control-Allow-Origin', '*')
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_OPTIONS(self):
        self.send_response(200)
        self.send_header('Access-Control-Allow-Origin', '*')
        self.send_header('Access-Control-Allow-Methods', 'GET, OPTIONS')
        self.send_header('Access-Control-Allow-Headers', 'Content-Type')
        self.end_headers()

    def do_GET(self):
        if self.path.startswith('/video_feed'):
            self.send_response(200)
            self.send_header('Access-Control-Allow-Origin', '*')
            self.send_header('Content-Type', 'multipart/x-mixed-replace; boundary=frame')
            self.send_header('Cache-Control', 'no-cache, no-store, must-revalidate')
            self.send_header('Pragma', 'no-cache')
            self.send_header('Expires', '0')
            self.end_headers()

            try:
                while True:
                    frame_bytes = GLOBAL_FRAME_BUFFER.get_jpeg()
                    if frame_bytes:
                        self.wfile.write(b'--frame\r\n')
                        self.wfile.write(b'Content-Type: image/jpeg\r\n')
                        self.wfile.write(f'Content-Length: {len(frame_bytes)}\r\n\r\n'.encode('utf-8'))
                        self.wfile.write(frame_bytes)
                        self.wfile.write(b'\r\n')
                    time.sleep(0.04)
            except (ConnectionResetError, BrokenPipeError):
                pass
            except Exception:
                pass

        elif self.path.startswith('/snapshot'):
            frame_bytes = GLOBAL_FRAME_BUFFER.get_jpeg()
            if frame_bytes:
                self.send_response(200)
                self.send_header('Access-Control-Allow-Origin', '*')
                self.send_header('Content-Type', 'image/jpeg')
                self.send_header('Content-Length', str(len(frame_bytes)))
                self.end_headers()
                self.wfile.write(frame_bytes)
            else:
                self.send_response(503)
                self.send_header('Access-Control-Allow-Origin', '*')
                self.send_header('Content-Type', 'text/plain')
                self.end_headers()
                self.wfile.write(b'Kamera belum siap')

        elif self.path.startswith('/set_store_status'):
            from urllib.parse import urlparse, parse_qs
            parsed = urlparse(self.path)
            params = parse_qs(parsed.query)
            status_param = params.get('status', ['open'])[0]
            is_open = (status_param.lower() in ['open', '1', 'true', 'buka'])
            GLOBAL_FRAME_BUFFER.set_store_status(is_open)
            self._send_json({"success": True, "is_open": is_open, "store_status": "open" if is_open else "closed"})

        elif self.path.startswith('/reset'):
            GLOBAL_FRAME_BUFFER.reset_counters()
            self._send_json({"success": True, "message": "Counters reset to 0"})

        elif self.path.startswith('/pause'):
            GLOBAL_FRAME_BUFFER.set_paused(True)
            self._send_json({"success": True, "paused": True, "running": False, "message": "Kamera dijeda (standby)"})

        elif self.path.startswith('/resume') or self.path.startswith('/start'):
            GLOBAL_FRAME_BUFFER.set_paused(False)
            self._send_json({"success": True, "paused": False, "running": True, "message": "Kamera dilanjutkan"})

        elif self.path.startswith('/shutdown') or self.path.startswith('/stop'):
            self._send_json({"success": True, "message": "Worker stream stopping"})
            import os
            threading.Thread(target=lambda: (time.sleep(0.3), os._exit(0)), daemon=True).start()

        elif self.path.startswith('/status'):
            stats = GLOBAL_FRAME_BUFFER.get_stats()
            paused = bool(stats.get("paused", False))
            is_active = (not paused) and ((time.time() - stats.get("updated_at", 0)) < 5.0)
            stats["is_active"] = is_active
            stats["worker_online"] = True
            self._send_json(stats)

        else:
            self.send_response(404)
            self.end_headers()


class ReusableThreadingHTTPServer(ThreadingHTTPServer):
    # Di Windows, SO_REUSEADDR mengizinkan DUA proses bind ke port yang sama tanpa error
    # (worker kamera bisa saling tertukar / terhitung ganda). Hanya aktifkan di Linux/macOS.
    allow_reuse_address = os.name != "nt"
    daemon_threads = True


class VideoStreamServer:
    """Server MJPEG yang berjalan di thread terpisah."""
    def __init__(self, host: Optional[str] = None, port: int = 8080):
        # Di server publik set VISION_STREAM_HOST=127.0.0.1 (diakses lewat api/vision_proxy.php)
        self.host = host or os.environ.get("VISION_STREAM_HOST", "").strip() or "0.0.0.0"
        self.port = port
        self.server: Optional[ThreadingHTTPServer] = None
        self.thread: Optional[threading.Thread] = None

    def start(self):
        try:
            self.server = ReusableThreadingHTTPServer((self.host, self.port), StreamHandler)
            self.thread = threading.Thread(target=self.server.serve_forever, daemon=True)
            self.thread.start()
            print(f"[StreamServer] Server streaming CCTV berjalan di http://127.0.0.1:{self.port}/video_feed")
        except OSError as e:
            # Port sudah dipakai (kemungkinan worker kamera ini sudah berjalan). Hentikan worker
            # agar tidak ada dua proses yang menghitung kamera yang sama.
            raise RuntimeError(f"Port streaming {self.port} sudah dipakai proses lain: {e}") from e

    def stop(self):
        if self.server:
            try:
                self.server.shutdown()
                self.server.server_close()
            except Exception:
                pass
