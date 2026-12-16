import os
from typing import Dict, Any, Optional
from pydantic import BaseModel, Field


def load_dotenv_if_present(env_path: Optional[str] = None) -> None:
    """Memuat variabel dari file .env di root proyek tanpa menimpa env sistem."""
    if env_path is None:
        env_path = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", ".env"))
    if not os.path.exists(env_path):
        return
    try:
        with open(env_path, "r", encoding="utf-8") as f:
            for raw_line in f:
                line = raw_line.strip()
                if not line or line.startswith("#") or "=" not in line:
                    continue
                k, v = line.split("=", 1)
                k = k.strip()
                v = v.strip().strip('"').strip("'")
                if k and not os.environ.get(k):
                    os.environ[k] = v
    except OSError:
        pass


load_dotenv_if_present()


class VisionWorkerConfig(BaseModel):
    video_source: str = Field(default="0", description="Index kamera lokal (misal '0' untuk webcam laptop) atau URL stream live RTSP")
    camera_id: str = Field(default="c0000000-0000-0000-0000-000000000001", description="ID Kamera UUID")
    session_id: Optional[str] = Field(default="e0000000-0000-0000-0000-000000000001", description="ID Sesi aktif")
    model_path: str = Field(default="vision/models/yolov8n.pt", description="Path bobot model YOLOv8n")
    confidence_threshold: float = Field(default=0.30, ge=0.05, le=0.95)
    iou_threshold: float = Field(default=0.45, ge=0.1, le=0.9)
    tracker_type: str = Field(default="vision/bytetrack_custom.yaml")

    # Koordinat garis virtual crossing (default sesuai dimensi video sample 480x368)
    line_coords: Dict[str, Any] = Field(
        default_factory=lambda: {
            "x1": 40,
            "y1": 184,
            "x2": 440,
            "y2": 184,
            "direction_in": "down",
            "offset": 25
        }
    )

    backend_api_url: str = Field(default="http://127.0.0.1:8000/api/v1")
    config_api_url: Optional[str] = Field(default=None, description="URL endpoint cv_config.php untuk mengambil konfigurasi kamera dari MySQL")
    heartbeat_api_url: Optional[str] = Field(default_factory=lambda: os.environ.get("PHP_HEARTBEAT_URL") or None, description="URL endpoint cv_heartbeat.php untuk mengirim telemetry worker")
    api_key: str = Field(default_factory=lambda: os.environ.get("CV_API_KEY", ""), description="API Key (header X-API-Key) untuk autentikasi endpoint CV")
    spool_file: str = Field(
        default_factory=lambda: os.environ.get(
            "CV_EVENT_SPOOL_FILE",
            os.path.abspath(os.path.join(os.path.dirname(__file__), "spool", "events_spool.jsonl"))
        ),
        description="Path berkas JSONL lokal untuk menyimpan sementara event yang gagal terkirim"
    )
    source_mode: str = Field(default="LIVE", description="Mode sumber data ('LIVE')")
    show_preview: bool = Field(default=False, description="Tampilkan jendela visual OpenCV")
    save_output_video: bool = Field(default=False, description="Simpan rekaman video beranotasi")
    start_frame: int = Field(default=0, description="Nomor frame awal pemrosesan")
    max_frames: Optional[int] = Field(default=None, description="Batasan jumlah frame uji coba")
    loop_video: bool = Field(default=False, description="Looping video jika mencapai EOF")
    enable_stream: bool = Field(default=True, description="Jalankan server streaming video MJPEG untuk browser")
    stream_port: int = Field(default=8080, description="Port HTTP server streaming MJPEG")
    frame_skip: int = Field(default=1, description="Lewati N frame untuk meningkatkan performa FPS")
    auto_reconnect: bool = Field(default=True, description="Koneksi ulang otomatis bila RTSP terputus")
    production_mode: bool = Field(
        default_factory=lambda: os.environ.get("APP_ENV", "development").strip().lower() == "production",
        description="Aktifkan pengaman mode produksi (menolak video sampel berulang)"
    )
