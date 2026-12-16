import json
import os
import queue
import threading
import time
from typing import Dict, Any, Optional, List
import requests

from vision.config import load_dotenv_if_present


class BackendEventDispatcher:
    """
    Dispatcher pengirim event penyeberangan ke REST API backend.
    Menggunakan antrian latar belakang (background queue thread)
    serta spooling JSONL lokal untuk mencegah kehilangan event saat jaringan putus
    atau antrian penuh, dan melakukan replay sebelum mengirim event baru.
    """

    RETRYABLE_STATUS_CODES = {401, 408, 429, 500, 502, 503, 504}
    NON_RETRYABLE_STATUS_CODES = {400, 422}

    def __init__(
        self,
        api_base_url: str = "http://127.0.0.1:8000/api/v1",
        max_queue_size: int = 500,
        api_key: Optional[str] = None,
        spool_file: Optional[str] = None,
        retry_cooldown_seconds: float = 5.0,
        request_timeout_seconds: float = 5.0,
    ):
        load_dotenv_if_present()

        url = api_base_url.strip()
        if url.endswith(".php") or url.endswith("/events"):
            self.api_url = url
        else:
            self.api_url = f"{url.rstrip('/')}/events"

        resolved_key = api_key if api_key is not None else os.environ.get("CV_API_KEY", "")
        self.api_key = resolved_key.strip()

        default_spool = os.environ.get(
            "CV_EVENT_SPOOL_FILE",
            os.path.abspath(os.path.join(os.path.dirname(__file__), "spool", "events_spool.jsonl"))
        )
        self.spool_file = os.path.abspath(spool_file if spool_file else default_spool)
        self.replay_file = f"{self.spool_file}.replay"

        self.retry_cooldown_seconds = retry_cooldown_seconds
        self.request_timeout_seconds = request_timeout_seconds
        self._next_replay_at = 0.0

        self._spool_lock = threading.Lock()
        self.event_queue = queue.Queue(maxsize=max_queue_size)
        self.is_running = True
        self.delivered_count = 0
        self.failed_count = 0
        self.spooled_count = 0

        if not self.api_key:
            print("[Dispatcher] Peringatan: CV_API_KEY / --api-key kosong; request tanpa header X-API-Key berisiko ditolak (HTTP 401).")

        # Jalankan worker thread pengirim
        self.worker_thread = threading.Thread(target=self._dispatch_loop, daemon=True)
        self.worker_thread.start()

    def _build_headers(self) -> Dict[str, str]:
        headers = {"Content-Type": "application/json"}
        if self.api_key:
            headers["X-API-Key"] = self.api_key
        return headers

    def _ensure_spool_dir(self) -> None:
        spool_dir = os.path.dirname(self.spool_file)
        if spool_dir:
            os.makedirs(spool_dir, exist_ok=True)

    def _append_to_spool(self, payload: Dict[str, Any]) -> bool:
        """Menyimpan payload event ke file JSONL lokal secara thread-safe."""
        line = json.dumps(payload, ensure_ascii=False)
        with self._spool_lock:
            try:
                self._ensure_spool_dir()
                with open(self.spool_file, "a", encoding="utf-8") as f:
                    f.write(line + "\n")
                    f.flush()
                self.spooled_count += 1
                return True
            except OSError as e:
                print(f"[Dispatcher] Gagal menulis spool lokal ({self.spool_file}): {e}")
                self.failed_count += 1
                return False

    def _has_pending_spool(self) -> bool:
        with self._spool_lock:
            for path in (self.replay_file, self.spool_file):
                if os.path.exists(path) and os.path.getsize(path) > 0:
                    return True
            return False

    def get_spool_count(self) -> int:
        """Menghitung jumlah baris event yang sedang tersimpan di spool lokal."""
        total = 0
        with self._spool_lock:
            for path in (self.replay_file, self.spool_file):
                if os.path.exists(path):
                    try:
                        with open(path, "r", encoding="utf-8") as f:
                            total += sum(1 for line in f if line.strip())
                    except OSError:
                        pass
        return total

    def _stage_replay_file(self) -> Optional[List[str]]:
        """Memindahkan isi spool aktif ke file .replay agar append baru tetap aman."""
        with self._spool_lock:
            # Jika masih ada sisa .replay dari percobaan/crash sebelumnya, utamakan itu dulu
            if os.path.exists(self.replay_file) and os.path.getsize(self.replay_file) > 0:
                pass
            elif os.path.exists(self.spool_file) and os.path.getsize(self.spool_file) > 0:
                try:
                    os.replace(self.spool_file, self.replay_file)
                except OSError as e:
                    print(f"[Dispatcher] Gagal menyiapkan file replay: {e}")
                    return None
            else:
                # Hapus file kosong jika ada
                for p in (self.replay_file, self.spool_file):
                    if os.path.exists(p) and os.path.getsize(p) == 0:
                        try:
                            os.remove(p)
                        except OSError:
                            pass
                return []

            try:
                with open(self.replay_file, "r", encoding="utf-8") as f:
                    lines = [ln.strip() for ln in f if ln.strip()]
                return lines
            except OSError as e:
                print(f"[Dispatcher] Gagal membaca file replay: {e}")
                return None

    def _rewrite_replay_remaining(self, remaining_lines: List[str]) -> None:
        """Menulis ulang sisa event yang belum berhasil direplay secara atomik."""
        with self._spool_lock:
            if not remaining_lines:
                if os.path.exists(self.replay_file):
                    try:
                        os.remove(self.replay_file)
                    except OSError:
                        pass
                return

            tmp_path = f"{self.replay_file}.tmp"
            try:
                self._ensure_spool_dir()
                with open(tmp_path, "w", encoding="utf-8") as f:
                    for ln in remaining_lines:
                        f.write(ln + "\n")
                    f.flush()
                os.replace(tmp_path, self.replay_file)
            except OSError as e:
                print(f"[Dispatcher] Gagal memperbarui file replay: {e}")

    def _send_payload(self, session: requests.Session, payload: Dict[str, Any]) -> str:
        """
        Mengirim satu payload ke backend.
        Mengembalikan:
        - "ok"    : HTTP 200/201
        - "drop"  : error permanen (400/422)
        - "retry" : error sementara / jaringan / 401 / 5xx
        """
        try:
            response = session.post(self.api_url, json=payload, timeout=self.request_timeout_seconds)
            if response.status_code in (200, 201):
                return "ok"
            if response.status_code in self.NON_RETRYABLE_STATUS_CODES:
                print(f"[Dispatcher] Payload ditolak permanen (HTTP {response.status_code}): {response.text}")
                return "drop"
            print(f"[Dispatcher] Gagal kirim event (HTTP {response.status_code}), akan di-spool: {response.text}")
            return "retry"
        except Exception as e:
            print(f"[Dispatcher] Error koneksi ke {self.api_url}: {e}")
            return "retry"

    def _replay_spool(self, session: requests.Session) -> bool:
        """
        Mereplay semua event dari file spool JSONL secara berurutan (FIFO).
        Mengembalikan True jika tidak ada sisa event gagal, False jika backend masih gagal.
        """
        lines = self._stage_replay_file()
        if lines is None:
            return False
        if not lines:
            return True

        print(f"[Dispatcher] Mereplay {len(lines)} event tertunda dari spool lokal...")
        for idx, raw_line in enumerate(lines):
            try:
                payload = json.loads(raw_line)
            except json.JSONDecodeError:
                self.failed_count += 1
                print("[Dispatcher] Baris spool rusak (invalid JSON), dilewati.")
                continue

            outcome = self._send_payload(session, payload)
            if outcome == "ok":
                self.delivered_count += 1
            elif outcome == "drop":
                self.failed_count += 1
            else:
                # Simpan sisa event mulai dari indeks saat ini
                self._rewrite_replay_remaining(lines[idx:])
                self._next_replay_at = time.monotonic() + self.retry_cooldown_seconds
                return False

        # Semua baris pada .replay selesai diproses
        self._rewrite_replay_remaining([])
        # Jika saat replay berjalan ada event baru masuk ke spool aktif, biarkan siklus berikut memprosesnya
        return True

    def dispatch(
        self,
        camera_id: str,
        session_id: Optional[str],
        timestamp_iso: str,
        direction: str,
        count_value: int,
        track_id: int,
        confidence: float,
        source_mode: str = "VIDEO",
        metadata: Optional[Dict[str, Any]] = None
    ) -> bool:
        """Menambahkan event ke antrian pengiriman (atau langsung ke spool JSONL jika antrian penuh)."""
        payload = {
            "camera_id": camera_id,
            "session_id": session_id,
            "event_timestamp": timestamp_iso,
            "direction": direction,
            "count_value": count_value,
            "track_id": track_id,
            "confidence": round(confidence, 3),
            "source_mode": source_mode,
            "metadata_json": metadata or {}
        }
        try:
            self.event_queue.put_nowait(payload)
            return True
        except queue.Full:
            print("[Dispatcher] Antrian event penuh, menyimpan event ke spool JSONL lokal.")
            return self._append_to_spool(payload)

    def _dispatch_loop(self):
        """Loop pengiriman HTTP POST di latar belakang dengan replay spool."""
        session = requests.Session()
        session.headers.update(self._build_headers())

        while self.is_running or not self.event_queue.empty():
            # Saat antrian kosong, cek secara berkala apakah ada spool tertunda yang siap direplay
            try:
                payload = self.event_queue.get(timeout=1.0)
            except queue.Empty:
                if self._has_pending_spool() and time.monotonic() >= self._next_replay_at:
                    self._replay_spool(session)
                continue

            # Replay spool lebih dulu sebelum mengirim event baru agar urutan terjaga
            if self._has_pending_spool():
                if time.monotonic() < self._next_replay_at:
                    # Masih dalam masa cooldown pasca-gagal: langsung spool event baru agar urutan FIFO terjaga
                    self._append_to_spool(payload)
                    self.event_queue.task_done()
                    continue

                replay_ok = self._replay_spool(session)
                if not replay_ok:
                    self._append_to_spool(payload)
                    self.event_queue.task_done()
                    continue

            outcome = self._send_payload(session, payload)
            if outcome == "ok":
                self.delivered_count += 1
            elif outcome == "drop":
                self.failed_count += 1
            else:
                self._append_to_spool(payload)
                self._next_replay_at = time.monotonic() + self.retry_cooldown_seconds

            self.event_queue.task_done()

    def stop(self, wait_completion: bool = True):
        """Menghentikan worker thread pengirim dengan memastikan sisa antrian diproses atau di-spool."""
        self.is_running = False
        if not wait_completion:
            # Kosongkan antrian ke spool terlebih dahulu agar worker_thread langsung berhenti setelah request aktif selesai
            self._drain_queue_to_spool()

        try:
            join_timeout = 5.0 if wait_completion else (self.request_timeout_seconds + 1.0)
            self.worker_thread.join(timeout=join_timeout)
        except Exception:
            pass

        self._drain_queue_to_spool()

    def _drain_queue_to_spool(self) -> None:
        while not self.event_queue.empty():
            try:
                leftover = self.event_queue.get_nowait()
                self._append_to_spool(leftover)
                self.event_queue.task_done()
            except queue.Empty:
                break
