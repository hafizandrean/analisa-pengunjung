"""
Runner Skrip Python AI Vision -> PHP Native Backend
Ayam Bang Jungko - Visitor Counting & Crowd Analytics

Skrip ini mengambil konfigurasi kamera (source_uri + line_coords) dari MySQL melalui
endpoint GET api/cv_config.php, mendeteksi pengunjung melintasi garis virtual dengan
YOLOv8 + ByteTrack, menyajikan MJPEG live streaming di port 8080, dan mengirimkan event
penyeberangan dengan header X-API-Key ke API PHP Native (api/events.php).
"""

import argparse
import os
import re
import sys
import time
from typing import Dict, Any, Optional
import requests

# Tambahkan direktori root ke path Python
sys.path.append(os.path.abspath(os.path.join(os.path.dirname(__file__), "..")))

from vision.config import VisionWorkerConfig, load_dotenv_if_present
from vision.worker import VisionWorker


def derive_sibling_endpoint(events_api_url: str, php_endpoint: str, explicit_url: Optional[str] = None) -> str:
    """Menurunkan URL endpoint PHP saudara (mis. cv_config.php / cv_heartbeat.php) dari URL events."""
    if explicit_url:
        return explicit_url.strip()
    url = events_api_url.strip()
    if url.endswith("/events.php"):
        return url[:-len("/events.php")] + f"/{php_endpoint}"
    if url.endswith("/events"):
        return url[:-len("/events")] + f"/{php_endpoint}"
    return f"{url.rstrip('/')}/{php_endpoint}"


def derive_config_api_url(events_api_url: str, explicit_config_url: Optional[str] = None) -> str:
    """Menurunkan URL api/cv_config.php dari URL endpoint events."""
    return derive_sibling_endpoint(events_api_url, "cv_config.php", explicit_config_url)


def fetch_camera_config_from_api(
    config_url: str,
    camera_id: str,
    api_key: str,
    retries: int = 4,
    retry_delay: float = 1.5,
) -> Optional[Dict[str, Any]]:
    """Mengambil konfigurasi kamera & koordinat garis dari MySQL via GET api/cv_config.php."""
    headers = {}
    if api_key:
        headers["X-API-Key"] = api_key

    last_err = None
    for attempt in range(1, max(1, retries) + 1):
        try:
            resp = requests.get(
                config_url,
                params={"camera_id": camera_id},
                headers=headers,
                timeout=8.0,
            )
            if resp.status_code == 200:
                data = resp.json()
                if data.get("ok"):
                    return data
                last_err = data.get("error", "Respons ok=false")
            elif resp.status_code in (401, 403, 404):
                print(f"[Error] Gagal mengambil konfigurasi dari {config_url} (HTTP {resp.status_code}): {resp.text}")
                return None
            else:
                last_err = f"HTTP {resp.status_code}: {resp.text}"
        except Exception as e:
            last_err = str(e)

        if attempt < retries:
            print(f"[Warning] Percobaan {attempt}/{retries} gagal fetch {config_url} ({last_err}). Mengulang dalam {retry_delay:.0f} detik...")
            time.sleep(retry_delay)

    print(f"[Warning] Gagal mengambil konfigurasi kamera dari {config_url}: {last_err}")
    return None


def is_sample_video_source(source: Any) -> bool:
    if not isinstance(source, str):
        return False
    normalized = source.replace("\\", "/").strip().lower()
    return normalized.endswith("samples/video_sample.mp4") or "video_sample.mp4" in normalized


def main() -> int:
    load_dotenv_if_present()

    default_api_url = os.environ.get("PHP_API_URL", "http://127.0.0.1:8000/api/events.php")
    default_port = int(os.environ.get("VISION_STREAM_PORT", "8080"))

    parser = argparse.ArgumentParser(description="Ayam Bang Jungko AI Vision Worker -> PHP Native")
    parser.add_argument("--camera-id", type=str, default="", help="ID Kamera di database (kosong = kamera aktif pertama)")
    parser.add_argument("--video", type=str, default=None, help="Override URL RTSP stream atau index webcam (dev: file video)")
    parser.add_argument("--api", type=str, default=default_api_url, help="URL endpoint API PHP Native (events.php)")
    parser.add_argument("--config-url", type=str, default=None, help="Override URL endpoint cv_config.php")
    parser.add_argument("--api-key", type=str, default=None, help="API Key (header X-API-Key). Default: baca env CV_API_KEY")
    parser.add_argument("--port", type=int, default=default_port, help="Port HTTP server live video streaming (default: 8080)")
    parser.add_argument("--show", action="store_true", help="Tampilkan jendela visualisasi GUI OpenCV di desktop")
    parser.add_argument("--no-loop", action="store_true", help="Nonaktifkan looping video ketika mencapai akhir")
    parser.add_argument("--no-stream", action="store_true", help="Nonaktifkan HTTP streaming ke web dashboard")
    parser.add_argument("--max-frames", type=int, default=None, help="Batas maksimal frame yang diproses")
    parser.add_argument("--prod", "--production", dest="production", action="store_true", help="Paksa mode produksi (menolak video sampel)")

    args = parser.parse_args()

    api_key = (args.api_key if args.api_key is not None else os.environ.get("CV_API_KEY", "")).strip()
    production_mode = args.production or (os.environ.get("APP_ENV", "development").strip().lower() == "production")
    config_url = derive_config_api_url(args.api, args.config_url)
    heartbeat_url = derive_sibling_endpoint(args.api, "cv_heartbeat.php", os.environ.get("PHP_HEARTBEAT_URL") or None)

    cam_data = fetch_camera_config_from_api(config_url, args.camera_id, api_key)
    cam_info = (cam_data or {}).get("camera") or {}
    effective_camera_id = str(cam_info.get("id") or args.camera_id or "cam-default")

    video_source = args.video
    if not video_source and cam_data:
        video_source = cam_data.get("source_uri") or cam_info.get("source_uri")

    line_coords = (cam_data or {}).get("line_coords") or {
        "x1": 120, "y1": 380,
        "x2": 1160, "y2": 380,
        "direction_in": "down",
        "offset": 35
    }

    if not video_source:
        print(
            "[ERROR] Sumber video tidak tersedia. Pastikan cv_config.php dapat diakses dengan CV_API_KEY yang valid "
            "dan kamera memiliki source_uri RTSP di MySQL, atau berikan --video secara eksplisit.",
            file=sys.stderr,
        )
        return 1

    if is_sample_video_source(video_source):
        if production_mode:
            print(
                f"[ERROR] Mode produksi menolak sumber sampel '{video_source}'. "
                "Ubah source_uri kamera di MySQL ke URL RTSP kamera asli!",
                file=sys.stderr,
            )
            return 1
        print(f"[WARNING] Worker menggunakan video sampel '{video_source}'. Pastikan produksi memakai RTSP kamera asli!")

    if isinstance(video_source, str) and video_source.isdigit():
        video_source_val = int(video_source)
    else:
        video_source_val = video_source

    is_live_stream = isinstance(video_source_val, int) or str(video_source_val).lower().startswith(("rtsp://", "rtsps://", "http://", "https://"))
    loop_video = (not args.no_loop) and (not is_live_stream) and (not production_mode)

    print("=" * 70)
    print("Ayam Bang Jungko — AI Vision Worker & Live CCTV Streamer")
    print("=" * 70)
    print(f"Kamera ID        : {effective_camera_id} ({cam_info.get('name', 'Kamera')})")
    print(f"Config API       : {config_url}")
    # Jangan tampilkan sandi kamera / kunci jembatan di log
    _safe_src = re.sub(r"(://[^:/@]*:)[^/]*@", r"\1***@", str(video_source_val))
    _safe_src = re.sub(r"([?&]k=)[^&]+", r"\1***", _safe_src)
    print(f"Sumber Video     : {_safe_src}")
    print(f"Garis Virtual    : ({line_coords.get('x1')},{line_coords.get('y1')}) -> ({line_coords.get('x2')},{line_coords.get('y2')}) [{line_coords.get('direction_in')}]")
    print(f"Target API PHP   : {args.api}")
    print(f"X-API-Key        : {'Terkonfigurasi' if api_key else 'KOSONG (peringatan!)'}")
    print(f"Live Stream Web  : {'Aktif di http://127.0.0.1:' + str(args.port) + '/video_feed' if not args.no_stream else 'Nonaktif'}")
    print(f"Looping Video    : {'Ya' if loop_video else 'Tidak'}")
    print(f"Mode Produksi    : {'Ya' if production_mode else 'Tidak'}")
    print(f"GUI Desktop      : {'Ya' if args.show else 'Tidak (Headless / Web-only)'}")
    print("=" * 70)

    # Spool event terpisah per kamera: beberapa worker berjalan bersamaan tidak boleh
    # menulis / me-replay berkas yang sama (risiko event hilang atau terkirim ganda).
    spool_file = os.environ.get("CV_EVENT_SPOOL_FILE") or os.path.abspath(os.path.join(
        os.path.dirname(__file__), "spool",
        "events_spool_" + re.sub(r"[^A-Za-z0-9_\-]", "_", effective_camera_id) + ".jsonl",
    ))

    config = VisionWorkerConfig(
        spool_file=spool_file,
        video_source=str(video_source_val),
        camera_id=effective_camera_id,
        backend_api_url=args.api,
        config_api_url=config_url,
        heartbeat_api_url=heartbeat_url,
        api_key=api_key,
        show_preview=args.show,
        max_frames=args.max_frames,
        loop_video=loop_video,
        enable_stream=not args.no_stream,
        stream_port=args.port,
        line_coords=line_coords,
        production_mode=production_mode,
    )

    worker = VisionWorker(config)
    try:
        summary = worker.run()
        print("\n" + "=" * 70)
        print("Pemrosesan Selesai!")
        print(f"Total Masuk (IN) : {summary.get('total_in', 0)}")
        print(f"Total Keluar (OUT): {summary.get('total_out', 0)}")
        print(f"Total Frame      : {summary.get('frames_processed', 0)}")
        print(f"Event Terkirim   : {worker.dispatcher.delivered_count}")
        print(f"Event Gagal      : {worker.dispatcher.failed_count}")
        print(f"Event Di-spool   : {worker.dispatcher.get_spool_count()}")
        print("=" * 70)
        return 0
    except KeyboardInterrupt:
        print("\nWorker dihentikan oleh pengguna.")
        return 0
    except Exception as e:
        print(f"\nError saat menjalankan worker: {e}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
