import sys
import types
from collections import deque
from typing import Dict, List, Any, Tuple, Optional
import numpy as np
from ultralytics import YOLO


def _ensure_lap_or_scipy_fallback() -> None:
    """Jika ekstensi C lap._lapjv diblokir (mis. Windows Application Control), sediakan fallback scipy."""
    if "lap" in sys.modules:
        return
    try:
        import lap  # noqa: F401
        _ = lap.__version__
    except (ImportError, OSError, AssertionError, AttributeError):
        from scipy.optimize import linear_sum_assignment

        fallback_lap = types.ModuleType("lap")
        fallback_lap.__version__ = "0.5.13-scipy"

        def _lapjv_scipy(cost_matrix: np.ndarray, extend_cost: bool = True, cost_limit: float = float("inf")):
            cm = np.asarray(cost_matrix, dtype=float)
            n_rows, n_cols = cm.shape
            x = np.full(n_rows, -1, dtype=int)
            y = np.full(n_cols, -1, dtype=int)
            if n_rows > 0 and n_cols > 0:
                row_ind, col_ind = linear_sum_assignment(cm)
                for r, c in zip(row_ind, col_ind):
                    if cm[r, c] <= cost_limit:
                        x[r] = int(c)
                        y[c] = int(r)
            return 0.0, x, y

        fallback_lap.lapjv = _lapjv_scipy
        sys.modules["lap"] = fallback_lap


_ensure_lap_or_scipy_fallback()


class ByteTrackTracker:
    """Modul pelacakan objek orang lintas-frame menggunakan ByteTrack."""

    def __init__(
        self,
        model_path: str = "vision/models/yolov8n.pt",
        tracker_config: str = "bytetrack.yaml",
        conf: float = 0.30,
        iou: float = 0.45,
        max_history_len: int = 30
    ):
        self.model = YOLO(model_path)
        self.tracker_config = tracker_config
        self.conf = conf
        self.iou = iou
        self.max_history_len = max_history_len
        # Menyimpan jejak koordinat centroid per track_id: {track_id: deque([(x, y), ...])}
        self.track_trajectories: Dict[int, deque] = {}
        # Menghitung frame tidak terdeteksi untuk pembersihan memori
        self.track_lost_count: Dict[int, int] = {}

    def track(self, frame: np.ndarray) -> List[Dict[str, Any]]:
        """Melacak orang pada frame dan mengembalikan list objek terlacak beserta track_id unik."""
        results = self.model.track(
            source=frame,
            persist=True,
            tracker=self.tracker_config,
            classes=[0],  # person
            conf=self.conf,
            iou=self.iou,
            verbose=False
        )

        active_tracks = []
        current_active_ids = set()

        if not results or len(results) == 0:
            self._increment_lost_tracks(current_active_ids)
            return active_tracks

        boxes = results[0].boxes
        if boxes is None or boxes.id is None:
            self._increment_lost_tracks(current_active_ids)
            return active_tracks

        for box in boxes:
            if box.id is None:
                continue

            track_id = int(box.id[0].cpu().numpy())
            xyxy = box.xyxy[0].cpu().numpy()
            conf = float(box.conf[0].cpu().numpy())

            x1, y1, x2, y2 = int(xyxy[0]), int(xyxy[1]), int(xyxy[2]), int(xyxy[3])
            
            # Filter objek terlalu kecil (noise / bayangan) sesuai standar referensi
            if (x2 - x1) < 20 or (y2 - y1) < 45:
                continue

            cx = (x1 + x2) // 2
            cy = (y1 + y2) // 2

            current_active_ids.add(track_id)

            if track_id not in self.track_trajectories:
                self.track_trajectories[track_id] = deque(maxlen=self.max_history_len)
            
            # Catat titik sebelumnya sebelum menambah yang baru
            prev_point = self.track_trajectories[track_id][-1] if len(self.track_trajectories[track_id]) > 0 else (cx, cy)
            self.track_trajectories[track_id].append((cx, cy))
            self.track_lost_count[track_id] = 0

            active_tracks.append({
                "track_id": track_id,
                "bbox": (x1, y1, x2, y2),
                "centroid": (cx, cy),
                "prev_centroid": prev_point,
                "confidence": conf,
                "trajectory": list(self.track_trajectories[track_id])
            })

        self._increment_lost_tracks(current_active_ids)
        return active_tracks

    def _increment_lost_tracks(self, active_ids: set, max_lost_frames: int = 45):
        """Membersihkan memori track yang sudah keluar dari jangkauan kamera."""
        to_delete = []
        for tid in self.track_trajectories:
            if tid not in active_ids:
                self.track_lost_count[tid] = self.track_lost_count.get(tid, 0) + 1
                if self.track_lost_count[tid] > max_lost_frames:
                    to_delete.append(tid)

        for tid in to_delete:
            del self.track_trajectories[tid]
            if tid in self.track_lost_count:
                del self.track_lost_count[tid]
