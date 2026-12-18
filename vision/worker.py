import os
import threading
import time
from datetime import datetime, timezone
try:
    from zoneinfo import ZoneInfo
except ImportError:
    from backports.zoneinfo import ZoneInfo
from typing import Dict, Any, Optional
import cv2
import numpy as np
import requests

from vision.config import VisionWorkerConfig
from vision.tracker import ByteTrackTracker
from vision.line_crossing import VirtualCountingLine
from vision.event_dispatcher import BackendEventDispatcher
from vision.stream_server import VideoStreamServer, GLOBAL_FRAME_BUFFER


class VisionWorker:
    """
    Worker pipeline pemrosesan video computer vision untuk sistem Ayam Bang Jungko:
    - Input: Stream RTSP/HTTP CCTV, webcam lokal, atau file video uji coba
    - Deteksi & Tracking: YOLOv8n + ByteTrack
    - Virtual Line Crossing: Evaluasi perpotongan garis & arah IN/OUT dengan cooldown
    - Stream Server: HTTP MJPEG server untuk live feed video di dashboard web
    - Dispatcher: Pengiriman event asinkron (X-API-Key + JSONL spool/replay) ke REST API PHP
    - Sinkronisasi Dinamis: Mengambil konfigurasi garis & jam operasional dari MySQL via api/cv_config.php
    """

    def __init__(self, config: VisionWorkerConfig):
        self.config = config

        self.tracker = ByteTrackTracker(
            model_path=config.model_path,
            tracker_config=config.tracker_type,
            conf=config.confidence_threshold,
            iou=config.iou_threshold
        )

        lc = config.line_coords
        self.line = VirtualCountingLine(
            pt1=(lc.get("x1", 120), lc.get("y1", 380)),
            pt2=(lc.get("x2", 1160), lc.get("y2", 380)),
            direction_in=lc.get("direction_in", "down"),
            offset=lc.get("offset", 35)
        )

        self.dispatcher = BackendEventDispatcher(
            api_base_url=config.backend_api_url,
            api_key=config.api_key,
            spool_file=config.spool_file
        )

        # Server HTTP MJPEG Streaming untuk Browser
        self.stream_server = None
        if config.enable_stream:
            GLOBAL_FRAME_BUFFER.set_connection_state(
                camera_id=config.camera_id,
                status="connecting",
                connecting=True,
                last_error=None,
            )
            self.stream_server = VideoStreamServer(port=config.stream_port)
            self.stream_server.start()

        # Metrik lokal sesi
        self.total_in = 0
        self.total_out = 0
        self.frames_processed = 0
        self.start_time: Optional[float] = None
        self.is_running = False

        # Pengaturan jam operasional & status harian
        self.settings: Dict[str, str] = {
            "timezone": "Asia/Jakarta",
            "opening_time": "10:00",
            "closing_time": "22:00",
            "auto_operating_hours": "1",
            "store_status": "open",
        }
        self.last_reset_day: Optional[str] = None
        self.manual_override: Optional[bool] = None
        self.is_open: bool = False
        self.operating_status_text: str = "Tutup"

        # Sinkronisasi konfigurasi awal dari API (MySQL) jika config_api_url diset
        self._sync_remote_config(initial=True)
        self._check_operating_hours_and_status()

    def _send_heartbeat_async(self, status_stream: str, fps: float = 0.0):
        """Mengirim telemetry heartbeat ke api/cv_heartbeat.php tanpa memblokir loop video."""
        if not self.config.heartbeat_api_url:
            return
        url = self.config.heartbeat_api_url
        headers = {"Content-Type": "application/json"}
        if self.config.api_key:
            headers["X-API-Key"] = self.config.api_key
        payload = {
            "id_kamera": self.config.camera_id,
            "status_stream": status_stream,
            "fps": round(float(fps), 1),
            "total_frame_diproses": int(self.frames_processed),
        }

        def _post():
            try:
                requests.post(url, json=payload, headers=headers, timeout=2.0)
            except Exception:
                pass

        threading.Thread(target=_post, daemon=True).start()

    def _get_tz(self):
        tz_name = self.settings.get("timezone", "Asia/Jakarta")
        try:
            return ZoneInfo(tz_name)
        except Exception:
            return timezone.utc

    def _apply_line_coords(self, coords: Dict[str, Any], actual_w: int = 1280, actual_h: int = 720):
        if not isinstance(coords, dict):
            return
        scale_x = actual_w / 1280.0
        scale_y = actual_h / 720.0

        def _num(key: str, default: float) -> float:
            # Nilai non-angka dari database tidak boleh membuat worker crash
            try:
                return float(coords.get(key, default))
            except (TypeError, ValueError):
                return float(default)

        pt1 = (int(_num("x1", 120) * scale_x), int(_num("y1", 380) * scale_y))
        pt2 = (int(_num("x2", 1160) * scale_x), int(_num("y2", 380) * scale_y))
        direction_in = str(coords.get("direction_in", "down")).lower()
        if direction_in not in ("down", "up", "left", "right"):
            direction_in = "down"
        offset = max(15, int(_num("offset", 35) * scale_y))

        if (self.line.x1, self.line.y1, self.line.x2, self.line.y2, self.line.direction_in, self.line.offset) != (pt1[0], pt1[1], pt2[0], pt2[1], direction_in, offset):
            self.line.update_coordinates(pt1=pt1, pt2=pt2, direction_in=direction_in, offset=offset)
            print(f"[VisionWorker] Sinkronisasi koordinat garis ({actual_w}x{actual_h}): P1={pt1}, P2={pt2}, Arah={direction_in}")

    def _sync_remote_config(self, actual_w: int = 1280, actual_h: int = 720, initial: bool = False):
        """Mengambil line_coords, app_settings, dan hitungan hari ini dari api/cv_config.php (MySQL)."""
        if not self.config.config_api_url:
            if initial:
                self._apply_line_coords(self.config.line_coords, actual_w, actual_h)
            return

        headers = {}
        if self.config.api_key:
            headers["X-API-Key"] = self.config.api_key

        try:
            resp = requests.get(
                self.config.config_api_url,
                params={"camera_id": self.config.camera_id},
                headers=headers,
                timeout=3.0
            )
            if resp.status_code != 200:
                if initial:
                    print(f"[VisionWorker] Peringatan: Gagal sinkronisasi cv_config.php (HTTP {resp.status_code})")
                    self._apply_line_coords(self.config.line_coords, actual_w, actual_h)
                return

            data = resp.json()
            if not data.get("ok"):
                return

            if isinstance(data.get("line_coords"), dict):
                self.config.line_coords = data["line_coords"]
                self._apply_line_coords(data["line_coords"], actual_w, actual_h)

            if isinstance(data.get("settings"), dict):
                for k, v in data["settings"].items():
                    self.settings[k] = str(v)

            if initial:
                tz = self._get_tz()
                today_str = datetime.now(tz).strftime("%Y-%m-%d")
                self.last_reset_day = today_str
                counts = data.get("today_counts") or {}
                if counts:
                    self.total_in = int(counts.get("total_in", 0))
                    self.total_out = int(counts.get("total_out", 0))
                    print(f"[VisionWorker] Sinkronisasi data awal hari ini ({today_str}): Masuk = {self.total_in}, Keluar = {self.total_out}")
        except Exception as e:
            if initial:
                print(f"[VisionWorker] Peringatan: Gagal memuat konfigurasi awal dari API: {e}")
                self._apply_line_coords(self.config.line_coords, actual_w, actual_h)

    def _check_operating_hours_and_status(self):
        """Mengecek status buka/tutup toko berdasarkan otomatisasi jam operasional atau kontrol manual tombol Buka/Tutup."""
        manual_status = GLOBAL_FRAME_BUFFER.stats.get("manual_store_status")
        if manual_status:
            with GLOBAL_FRAME_BUFFER.lock:
                GLOBAL_FRAME_BUFFER.stats["manual_store_status"] = None
            self.manual_override = (manual_status == "open")
            self.settings["store_status"] = manual_status

        tz = self._get_tz()
        now_dt = datetime.now(tz)
        today_str = now_dt.strftime("%Y-%m-%d")
        current_hm = now_dt.strftime("%H:%M")

        open_hm = self.settings.get("opening_time", "10:00")
        close_hm = self.settings.get("closing_time", "22:00")
        auto_active = self.settings.get("auto_operating_hours", "1") == "1"

        if auto_active:
            if open_hm <= close_hm:
                is_within_hours = (open_hm <= current_hm < close_hm)
            else:
                is_within_hours = (current_hm >= open_hm or current_hm < close_hm)

            if self.manual_override is not None:
                self.is_open = self.manual_override
                if self.is_open:
                    if current_hm < open_hm:
                        self.operating_status_text = f"Buka Awal (Jadwal: {open_hm})"
                    elif current_hm >= close_hm:
                        self.operating_status_text = f"Buka Lembur (Lewat {close_hm})"
                    else:
                        self.operating_status_text = f"Buka ({open_hm} - {close_hm})"
                else:
                    self.operating_status_text = "Tutup (Manual)"
            else:
                self.is_open = is_within_hours
                if self.is_open:
                    self.operating_status_text = f"Buka ({open_hm} - {close_hm})"
                else:
                    self.operating_status_text = f"Tutup (Buka {open_hm})"
        else:
            db_status = self.settings.get("store_status", "closed")
            if self.manual_override is not None:
                self.is_open = self.manual_override
            else:
                self.is_open = (db_status == "open")

            self.operating_status_text = "Buka (Mode Manual)" if self.is_open else "Tutup (Mode Manual)"

        # Saat berganti hari baru, reset counter harian dan segarkan dari server
        if self.last_reset_day is not None and self.last_reset_day != today_str:
            self.manual_override = None
            self.last_reset_day = today_str
            self.total_in = 0
            self.total_out = 0
            self._sync_remote_config(initial=True)

    def run(self) -> Dict[str, Any]:
        """Menjalankan loop pemrosesan video live stream atau kamera webcam."""
        source_input = self.config.video_source
        is_device_index = source_input.isdigit() if isinstance(source_input, str) else isinstance(source_input, int)
        is_stream = isinstance(source_input, str) and source_input.lower().startswith(("rtsp://", "rtsps://", "http://", "https://"))

        reconnect_delay = 2.0
        max_reconnect_delay = 30.0

        def open_capture():
            if is_device_index:
                backend = cv2.CAP_DSHOW if os.name == "nt" else cv2.CAP_ANY
                c = cv2.VideoCapture(int(source_input), backend)
                c.set(cv2.CAP_PROP_BUFFERSIZE, 1)
            elif is_stream:
                # FFmpeg >= 5 (OpenCV 4.8+) tidak lagi mengenal "stimeout" -> diabaikan & open macet 30 detik.
                # Gunakan "timeout" (mikrodetik) + batas waktu open/read bawaan OpenCV agar gagal cepat (~5 detik).
                # Sumber HTTP (mis. jembatan kamera Tapo cloud) butuh waktu negosiasi relay ±5-10 detik
                is_http = source_input.lower().startswith(("http://", "https://"))
                os.environ["OPENCV_FFMPEG_CAPTURE_OPTIONS"] = (
                    "fflags;nobuffer|flags;low_delay|timeout;20000000" if is_http
                    else "rtsp_transport;tcp|fflags;nobuffer|flags;low_delay|timeout;5000000"
                )
                open_ms, read_ms = (25000, 20000) if is_http else (5000, 5000)
                c = cv2.VideoCapture(source_input, cv2.CAP_FFMPEG, [
                    cv2.CAP_PROP_OPEN_TIMEOUT_MSEC, open_ms,
                    cv2.CAP_PROP_READ_TIMEOUT_MSEC, read_ms,
                ])
                c.set(cv2.CAP_PROP_BUFFERSIZE, 1)
            else:
                if not os.path.exists(source_input):
                    raise FileNotFoundError(f"Sumber video tidak ditemukan: {source_input}")
                c = cv2.VideoCapture(source_input)
            return c

        cap = open_capture()
        if not cap.isOpened() and not is_stream:
            raise RuntimeError(f"Gagal membuka sumber video: {self.config.video_source}")

        if not cap.isOpened() and is_stream and self.config.enable_stream:
            GLOBAL_FRAME_BUFFER.set_connection_state(
                camera_id=self.config.camera_id,
                status="error",
                connecting=True,
                last_error="Gagal membuka stream kamera. Periksa IP, port, username/password, atau merek kamera.",
            )

        width = int(cap.get(cv2.CAP_PROP_FRAME_WIDTH)) or 1280
        height = int(cap.get(cv2.CAP_PROP_FRAME_HEIGHT)) or 720
        fps = cap.get(cv2.CAP_PROP_FPS) or 25.0
        total_video_frames = int(cap.get(cv2.CAP_PROP_FRAME_COUNT))

        self._apply_line_coords(self.config.line_coords, width, height)
        print(f"[VisionWorker] Memulai pemrosesan video: {width}x{height} @ {fps:.1f} FPS, Total: {total_video_frames} frames")
        print(f"[VisionWorker] Garis Virtual Aktif: ({self.line.x1}, {self.line.y1}) -> ({self.line.x2}, {self.line.y2}), Arah Masuk: {self.line.direction_in}")

        self.is_running = True
        self.start_time = time.time()
        flash_counter = 0
        last_fps_calc = time.time()
        last_config_sync = time.time()
        last_heartbeat = 0.0
        fps_frame_count = 0
        current_fps = fps

        if self.config.start_frame > 0:
            cap.set(cv2.CAP_PROP_POS_FRAMES, self.config.start_frame)
            self.frames_processed = self.config.start_frame

        processed_in_this_run = 0
        was_paused = False

        try:
            while self.is_running:
                if GLOBAL_FRAME_BUFFER.is_paused():
                    was_paused = True
                    if cap is not None:
                        cap.release()
                        cap = None
                    now_pause = time.time()
                    if now_pause - last_heartbeat >= 30.0:
                        last_heartbeat = now_pause
                        self._send_heartbeat_async("offline", 0.0)
                    time.sleep(0.5)
                    continue

                if cap is None:
                    reconnect_delay = 2.0
                    cap = open_capture()

                ret, frame = cap.read()

                if not ret or frame is None:
                    if is_stream and self.config.auto_reconnect:
                        if self.config.enable_stream:
                            GLOBAL_FRAME_BUFFER.set_connection_state(
                                camera_id=self.config.camera_id,
                                status="error",
                                connecting=True,
                                last_error="Kamera tidak merespons. Pastikan kamera menyala, IP kamera benar, dan laptop terhubung ke Wi-Fi yang sama dengan kamera (atau username/password RTSP ditolak). Mencoba menghubungkan ulang...",
                            )
                        print(f"[VisionWorker] Sambungan stream RTSP terputus. Mencoba reconnect dalam {reconnect_delay:.1f} detik...")
                        cap.release()
                        time.sleep(reconnect_delay)
                        reconnect_delay = min(reconnect_delay * 1.5, max_reconnect_delay)
                        cap = open_capture()
                        continue
                    elif self.config.loop_video and not is_stream:
                        cap.set(cv2.CAP_PROP_POS_FRAMES, 0)
                        continue
                    else:
                        print("[VisionWorker] Akhir berkas video tercapai (EOF).")
                        break

                frame_h, frame_w = frame.shape[:2]
                if frame_w > 0 and frame_h > 0 and (frame_w != width or frame_h != height or was_paused):
                    width, height = frame_w, frame_h
                    was_paused = False
                    self._sync_remote_config(width, height, initial=False)
                    self._apply_line_coords(self.config.line_coords, width, height)

                reconnect_delay = 2.0
                self.frames_processed += 1
                processed_in_this_run += 1
                fps_frame_count += 1

                if GLOBAL_FRAME_BUFFER.stats.get("reset_requested"):
                    self.total_in = 0
                    self.total_out = 0
                    with GLOBAL_FRAME_BUFFER.lock:
                        GLOBAL_FRAME_BUFFER.stats["reset_requested"] = False
                    print("[VisionWorker] Permintaan reset manual diterima: Hitungan dikembalikan ke 0.")

                now_time = time.time()
                if now_time - last_fps_calc >= 1.0:
                    current_fps = fps_frame_count / (now_time - last_fps_calc)
                    fps_frame_count = 0
                    last_fps_calc = now_time

                tracks = self.tracker.track(frame)
                active_ids = {t["track_id"] for t in tracks}

                for t in tracks:
                    track_id = t["track_id"]
                    curr_c = t["centroid"]
                    prev_c = t["prev_centroid"]
                    conf = t["confidence"]

                    crossing_dir = self.line.evaluate_crossing(
                        track_id=track_id,
                        curr_centroid=curr_c,
                        prev_centroid=prev_c,
                        current_frame=self.frames_processed
                    )

                    if crossing_dir:
                        flash_counter = 12

                        if self.is_open:
                            now_iso = datetime.now(timezone.utc).isoformat()
                            if crossing_dir == "IN":
                                self.total_in += 1
                            elif crossing_dir == "OUT":
                                self.total_out += 1

                            print(f"[VisionWorker] DETEKSI: Pengunjung #{track_id} melintas {crossing_dir} (Total Masuk: {self.total_in}, Keluar: {self.total_out})")

                            self.dispatcher.dispatch(
                                camera_id=self.config.camera_id,
                                session_id=self.config.session_id,
                                timestamp_iso=now_iso,
                                direction=crossing_dir,
                                count_value=1,
                                track_id=track_id,
                                confidence=conf,
                                source_mode=self.config.source_mode,
                                metadata={
                                    "frame_number": self.frames_processed,
                                    "bbox": t["bbox"],
                                    "fps": round(current_fps, 2)
                                }
                            )
                        else:
                            print(f"[VisionWorker] Tamu #{track_id} melintas {crossing_dir} saat restoran tutup ({self.operating_status_text}), gerakan diabaikan.")

                if self.frames_processed % 30 == 0:
                    self.line.cleanup_old_tracks(active_ids)
                    self._check_operating_hours_and_status()

                if self.config.config_api_url and (now_time - last_config_sync >= 15.0):
                    last_config_sync = now_time
                    self._sync_remote_config(width, height, initial=False)

                if now_time - last_heartbeat >= 30.0:
                    last_heartbeat = now_time
                    self._send_heartbeat_async("online", current_fps)

                annotated_frame = frame.copy()
                self._draw_annotations(annotated_frame, tracks, flash_counter > 0, current_fps)
                if flash_counter > 0:
                    flash_counter -= 1

                if self.config.enable_stream:
                    GLOBAL_FRAME_BUFFER.update(
                        annotated_frame,
                        stats={
                            "status": "running",
                            "camera_id": self.config.camera_id,
                            "connecting": False,
                            "last_error": None,
                            "total_in": self.total_in,
                            "total_out": self.total_out,
                            "fps": round(current_fps, 1),
                            "frame_number": self.frames_processed,
                            "is_open": self.is_open,
                            "store_status": "open" if self.is_open else "closed",
                            "operating_status": self.operating_status_text,
                            "opening_time": self.settings.get("opening_time", "10:00"),
                            "closing_time": self.settings.get("closing_time", "22:00"),
                            "auto_operating_hours": self.settings.get("auto_operating_hours", "1") == "1",
                        },
                        quality=65
                    )

                if self.config.show_preview:
                    cv2.imshow("Ayam Bang Jungko - CCTV Analytics", annotated_frame)
                    key = cv2.waitKey(1) & 0xFF
                    if key in [ord("q"), 27]:
                        print("[VisionWorker] Pengguna menghentikan pemrosesan.")
                        break

                if self.config.max_frames and processed_in_this_run >= self.config.max_frames:
                    print(f"[VisionWorker] Batas frame uji coba ({self.config.max_frames}) tercapai.")
                    break

        finally:
            self._send_heartbeat_async("offline", 0.0)
            if cap is not None:
                cap.release()
            if self.config.show_preview:
                cv2.destroyAllWindows()
            self.dispatcher.stop()
            if self.stream_server:
                self.stream_server.stop()

        elapsed = time.time() - (self.start_time or time.time())
        avg_fps = self.frames_processed / max(elapsed, 0.001)

        result_summary = {
            "total_in": self.total_in,
            "total_out": self.total_out,
            "total_count": self.total_in + self.total_out,
            "frames_processed": self.frames_processed,
            "elapsed_seconds": round(elapsed, 2),
            "average_fps": round(avg_fps, 2),
            "events_delivered": self.dispatcher.delivered_count,
            "events_failed": self.dispatcher.failed_count
        }

        print("\n=== Ringkasan Eksekusi Vision Worker ===")
        print(f"Total Masuk (IN) : {self.total_in}")
        print(f"Total Keluar (OUT): {self.total_out}")
        print(f"Frame Diproses    : {self.frames_processed} ({avg_fps:.1f} FPS)")
        print(f"Event Terkirim    : {self.dispatcher.delivered_count}")

        return result_summary

    def _draw_annotations(self, frame: np.ndarray, tracks: list, is_crossing: bool, current_fps: float):
        """Menggambar visualisasi deteksi, garis virtual, dan HUD metrik pada frame."""
        if self.config.show_preview:
            line_color = (0, 255, 255) if is_crossing else (22, 115, 249)
            cv2.line(
                frame,
                (self.line.x1, self.line.y1),
                (self.line.x2, self.line.y2),
                line_color,
                3
            )

            cv2.circle(frame, (self.line.x1, self.line.y1), 7, (16, 185, 129), -1)
            cv2.circle(frame, (self.line.x1, self.line.y1), 7, (255, 255, 255), 2)
            cv2.putText(frame, "P1", (self.line.x1 - 10, self.line.y1 - 12), cv2.FONT_HERSHEY_SIMPLEX, 0.45, (16, 185, 129), 2)

            cv2.circle(frame, (self.line.x2, self.line.y2), 7, (246, 130, 59), -1)
            cv2.circle(frame, (self.line.x2, self.line.y2), 7, (255, 255, 255), 2)
            cv2.putText(frame, "P2", (self.line.x2 - 10, self.line.y2 - 12), cv2.FONT_HERSHEY_SIMPLEX, 0.45, (246, 130, 59), 2)

            cv2.line(
                frame,
                (self.line.x1, max(0, self.line.y1 - self.line.offset)),
                (self.line.x2, max(0, self.line.y2 - self.line.offset)),
                (148, 163, 184),
                1
            )
            cv2.line(
                frame,
                (self.line.x1, self.line.y1 + self.line.offset),
                (self.line.x2, self.line.y2 + self.line.offset),
                (148, 163, 184),
                1
            )

        for t in tracks:
            x1, y1, x2, y2 = t["bbox"]
            tid = t["track_id"]
            cx, cy = t["centroid"]
            conf = t.get("confidence", 0.0)
            traj = t.get("trajectory", [])

            if len(traj) > 1:
                for i in range(1, len(traj)):
                    alpha = i / len(traj)
                    color = (int(16 * alpha), int(185 * alpha), int(129 * alpha))
                    cv2.line(frame, traj[i - 1], traj[i], color, 2)

            cv2.rectangle(frame, (x1, y1), (x2, y2), (16, 185, 129), 2)
            cv2.circle(frame, (cx, cy), 4, (0, 0, 255), -1)

            conf_pct = int(conf * 100)
            label = f"Tamu #{tid} {conf_pct}%"
            (tw, th), _ = cv2.getTextSize(label, cv2.FONT_HERSHEY_SIMPLEX, 0.42, 1)

            cv2.rectangle(frame, (x1, max(0, y1 - th - 8)), (x1 + tw + 10, max(th + 8, y1)), (15, 23, 42), -1)
            cv2.putText(
                frame,
                label,
                (x1 + 5, max(th + 2, y1 - 4)),
                cv2.FONT_HERSHEY_SIMPLEX,
                0.42,
                (255, 255, 255),
                1
            )

        if self.config.show_preview:
            h_panel = 125 if not self.is_open else 105
            overlay = frame.copy()
            cv2.rectangle(overlay, (15, 15), (285, h_panel), (15, 23, 42), -1)
            cv2.addWeighted(overlay, 0.75, frame, 0.25, 0, frame)
            cv2.rectangle(frame, (15, 15), (285, h_panel), (51, 65, 85), 1)

            cv2.putText(frame, f"MASUK   : {self.total_in}", (30, 42), cv2.FONT_HERSHEY_SIMPLEX, 0.58, (16, 185, 129), 2)
            cv2.putText(frame, f"KELUAR  : {self.total_out}", (30, 70), cv2.FONT_HERSHEY_SIMPLEX, 0.58, (59, 130, 246), 2)
            cv2.putText(frame, f"LIVE @ {current_fps:.1f} FPS", (30, 94), cv2.FONT_HERSHEY_SIMPLEX, 0.42, (148, 163, 184), 1)
            if not self.is_open:
                cv2.putText(frame, f"STATUS  : {self.operating_status_text}", (30, 116), cv2.FONT_HERSHEY_SIMPLEX, 0.38, (0, 165, 255), 1)
