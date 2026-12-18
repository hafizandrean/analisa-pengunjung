"""
KONTIVA — Jembatan Kamera Tapo lewat Cloud TP-Link (tanpa port forwarding, tanpa alat tambahan).

Kamera Tapo selalu terhubung KELUAR ke cloud TP-Link. Aplikasi Tapo menonton dari jauh
lewat "relay" cloud tersebut. Jembatan ini memakai jalur yang sama: login dengan akun
Tapo restoran (sekali, termasuk kode verifikasi), lalu menarik video H.264 (MPEG-TS)
LANGSUNG dari kamera lewat relay dan menyajikannya ke worker AI di server:

    http://127.0.0.1:8700/stream/<device_id>.ts?res=VGA&k=<kunci>

Endpoint admin (dipanggil PHP, wajib header X-Bridge-Key):
    GET  /status            status akun
    POST /login             {"email","password"} -> ok | mfa
    POST /mfa               {"code"}
    POST /mfa/resend        {"method": "app"|"email"}
    POST /logout
    GET  /cameras           daftar kamera di akun Tapo

Hanya mendengar di 127.0.0.1. Password TIDAK disimpan (hanya di memori selama proses
verifikasi, maks 10 menit); yang disimpan hanya token sesi (file 0600).

Protokol dipelajari dari proyek open-source ontapo (MIT, © Norielle Cruz) dan tapo-view.
Ini BUKAN API resmi TP-Link: bila TP-Link mengubah sistemnya, modul ini perlu diperbarui.
"""
from __future__ import annotations

import base64
import hashlib
import hmac
import json
import os
import re
import socket
import ssl
import sys
import threading
import time
import uuid
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from typing import Any, Dict, List, Optional, Tuple
from urllib.parse import parse_qs, urlparse

import requests

# ---------------------------------------------------------------------------
# Konstanta identitas aplikasi Tapo (nilai publik dari aplikasi Android resmi)
# ---------------------------------------------------------------------------
APP_TYPE = "TP-Link_Tapo_Android"
APP_VERSION = "3.20.512"
_ACCESS_KEY = "e37525375f8845999bcc56d5e6faa76d"
_SECRET_KEY = "314bc6700b3140ca80bc655e527cb062"
_TIMESTAMP = "9999999999"

LOGIN_BASE = "https://n-wap.i.tplinkcloud.com"
DEFAULT_APP_SERVER = "aps1-app-server.iot.i.tplinkcloud.com"   # ap-southeast-1 (Indonesia)
DEFAULT_CIPC_HOST = "aps1-cipc-api.i.tplinkcloud.com"

CLIENT_BOUNDARY = "--client-stream-boundary--"
DEVICE_BOUNDARY = b"--device-stream-boundary--"
MAX_PART = 16 << 20
IDLE_TIMEOUT = 30.0          # relay diam selama ini -> dianggap putus
HEARTBEAT_EVERY = 20.0
MFA_PENDING_TTL = 600        # password disimpan di memori maksimal 10 menit selama verifikasi
REFRESH_EVERY = 30 * 60      # perbarui token tiap 30 menit

MFA_APP = 1
MFA_EMAIL = 2

HERE = os.path.dirname(os.path.abspath(__file__))
CA_FILE = os.path.join(HERE, "tapo_ca.pem")
STATE_FILE = os.environ.get("TAPO_STATE_FILE", "/opt/kontiva-cv/tapo/state.json")
BRIDGE_KEY = os.environ.get("TAPO_BRIDGE_KEY", "")
BIND_HOST = "127.0.0.1"
BIND_PORT = int(os.environ.get("TAPO_BRIDGE_PORT", "8700"))
DEVICE_ID_RE = re.compile(r"^[A-Za-z0-9]{8,80}$")


def log(msg: str) -> None:
    print(f"[TapoBridge] {msg}", flush=True)


class TapoError(Exception):
    """Kesalahan yang aman ditampilkan ke pengguna (pesan Bahasa Indonesia)."""


class NeedRelogin(TapoError):
    pass


# ---------------------------------------------------------------------------
# HTTP ke cloud TP-Link
# ---------------------------------------------------------------------------
def _ssl_context() -> ssl.SSLContext:
    ctx = ssl.create_default_context()
    if os.path.exists(CA_FILE):
        ctx.load_verify_locations(cafile=CA_FILE)
    return ctx


class _CaAdapter(requests.adapters.HTTPAdapter):
    """requests memakai CA sistem + CA TP-Link (sebagian host *.tplinkcloud.com memakai CA privat)."""

    def init_poolmanager(self, *args, **kwargs):
        kwargs["ssl_context"] = _ssl_context()
        return super().init_poolmanager(*args, **kwargs)


def _http() -> requests.Session:
    s = requests.Session()
    s.mount("https://", _CaAdapter())
    return s


def _sign(path: str, body: bytes) -> Dict[str, str]:
    content_md5 = base64.b64encode(hashlib.md5(body).digest()).decode()
    nonce = uuid.uuid4().hex.upper()
    sign_str = f"{content_md5}\n{_TIMESTAMP}\n{nonce}\n{path}"
    sig = hmac.new(_SECRET_KEY.encode(), sign_str.encode(), hashlib.sha1).hexdigest()
    return {
        "Content-Type": "application/json; charset=UTF-8",
        "Content-MD5": content_md5,
        "X-Authorization": f"Timestamp={_TIMESTAMP}, Nonce={nonce}, AccessKey={_ACCESS_KEY}, Signature={sig}",
        "User-Agent": f"TP-Link_Tapo_Android/{APP_VERSION}(kontiva;Android 15)",
    }


def _json(resp: requests.Response) -> Dict[str, Any]:
    try:
        data = resp.json()
        return data if isinstance(data, dict) else {}
    except ValueError:
        return {}


# ---------------------------------------------------------------------------
# Akun Tapo
# ---------------------------------------------------------------------------
class TapoAccount:
    def __init__(self, state_file: str):
        self.state_file = state_file
        self.lock = threading.RLock()
        self.http = _http()
        self.email = ""
        self.token = ""
        self.refresh_token = ""
        self.terminal_uuid = uuid.uuid4().hex.upper()
        self.account_base = LOGIN_BASE
        self.app_server = DEFAULT_APP_SERVER
        self.cipc_host = DEFAULT_CIPC_HOST
        self.linked_at = 0
        self.last_refresh = 0
        self.last_error = ""
        # Verifikasi dua langkah yang sedang berjalan (password hanya di memori)
        self._pending: Optional[Dict[str, Any]] = None
        self._load()

    # -- penyimpanan --------------------------------------------------------
    def _load(self) -> None:
        try:
            with open(self.state_file, "r", encoding="utf-8") as f:
                d = json.load(f)
        except (OSError, ValueError):
            return
        self.email = d.get("email", "")
        self.token = d.get("token", "")
        self.refresh_token = d.get("refreshToken", "")
        self.terminal_uuid = d.get("terminalUUID") or self.terminal_uuid
        self.account_base = d.get("accountBase") or LOGIN_BASE
        self.app_server = d.get("appServer") or DEFAULT_APP_SERVER
        self.cipc_host = d.get("cipcHost") or DEFAULT_CIPC_HOST
        self.linked_at = int(d.get("linkedAt") or 0)
        self.last_refresh = int(d.get("lastRefresh") or 0)

    def _save(self) -> None:
        d = {
            "email": self.email, "token": self.token, "refreshToken": self.refresh_token,
            "terminalUUID": self.terminal_uuid, "accountBase": self.account_base,
            "appServer": self.app_server, "cipcHost": self.cipc_host,
            "linkedAt": self.linked_at, "lastRefresh": self.last_refresh,
        }
        os.makedirs(os.path.dirname(self.state_file), mode=0o700, exist_ok=True)
        tmp = self.state_file + ".tmp"
        fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
        with os.fdopen(fd, "w", encoding="utf-8") as f:
            json.dump(d, f)
        os.replace(tmp, self.state_file)

    @property
    def linked(self) -> bool:
        return bool(self.token)

    def status(self) -> Dict[str, Any]:
        with self.lock:
            pending = self._pending_valid()
            return {
                "linked": self.linked,
                "email": _mask_email(self.email) if self.email else "",
                "linked_at": self.linked_at,
                "last_refresh": self.last_refresh,
                "mfa_pending": bool(pending),
                "mfa_method": (pending or {}).get("method_label", ""),
                "last_error": self.last_error,
            }

    # -- login --------------------------------------------------------------
    def _post_signed(self, path: str, body_obj: Dict[str, Any]) -> Tuple[int, Dict[str, Any]]:
        body = json.dumps(body_obj).encode()
        r = self.http.post(self.account_base + path, data=body, headers=_sign(path, body), timeout=25)
        return r.status_code, _json(r)

    def login(self, email: str, password: str) -> Dict[str, Any]:
        email = email.strip()
        if not email or not password:
            raise TapoError("Email dan password akun Tapo wajib diisi.")
        with self.lock:
            self.account_base = LOGIN_BASE
            self.terminal_uuid = uuid.uuid4().hex.upper()
            body = {
                "appType": APP_TYPE, "appVersion": APP_VERSION,
                "cloudUserName": email, "cloudPassword": password,
                "platform": "Android 15", "refreshTokenNeeded": True,
                "terminalUUID": self.terminal_uuid, "terminalName": "KONTIVA Server",
                "terminalMeta": "kontiva",
            }
            _, data = self._post_signed("/api/v2/account/login", body)
            result = data.get("result") or {}
            # Akun terdaftar di region lain -> ikuti alamat server yang benar lalu ulangi sekali
            alt = (result.get("appServerUrlV2") or "").rstrip("/")
            if not result.get("token") and not result.get("MFAProcessId") and alt and alt != self.account_base:
                self.account_base = alt
                _, data = self._post_signed("/api/v2/account/login", body)
                result = data.get("result") or {}

            if result.get("token"):
                self._finish_login(email, result)
                return {"status": "ok"}

            proc = result.get("MFAProcessId") or result.get("mfaProcessId")
            if proc:
                self._pending = {
                    "email": email, "password": password, "process_id": proc,
                    "types": result.get("supportedMFATypes") or [],
                    "expires": time.time() + MFA_PENDING_TTL,
                    "mfa_type": MFA_APP, "method_label": "",
                }
                sent = self._send_code("app")
                return {"status": "mfa", "sent_to": sent}

            raise TapoError(_login_error_message(data))

    def _send_code(self, method: str) -> str:
        """Kirim kode verifikasi. method: 'app' (notifikasi aplikasi Tapo) atau 'email'."""
        p = self._pending_valid()
        if not p:
            raise TapoError("Sesi verifikasi sudah habis. Silakan masuk lagi.")
        common = {"appType": APP_TYPE, "cloudUserName": p["email"], "terminalUUID": self.terminal_uuid}
        attempts: List[Tuple[str, Dict[str, Any], int, str]] = []
        if method == "app":
            attempts.append(("/api/v2/account/getPushVC4TerminalMFA",
                             {**common, "cloudPassword": p["password"]}, MFA_APP, "aplikasi Tapo"))
            attempts.append(("/api/v2/account/getPushVC4TerminalMFA",
                             {**common, "MFAProcessId": p["process_id"], "MFAType": MFA_APP}, MFA_APP, "aplikasi Tapo"))
        attempts.append(("/api/v2/account/getEmailVC4TerminalMFA",
                         {**common, "cloudPassword": p["password"], "locale": "en_US"}, MFA_EMAIL, "email"))
        attempts.append(("/api/v2/account/getPushVC4TerminalMFA",
                         {**common, "MFAProcessId": p["process_id"], "MFAType": MFA_EMAIL}, MFA_EMAIL, "email"))
        for path, body, mfa_type, label in attempts:
            try:
                status, data = self._post_signed(path, body)
            except requests.RequestException:
                continue
            if status == 200 and int(data.get("error_code", 0) or 0) == 0:
                p["mfa_type"] = mfa_type
                p["method_label"] = label
                return label
        raise TapoError("Gagal mengirim kode verifikasi. Coba lagi beberapa saat.")

    def resend_code(self, method: str) -> Dict[str, Any]:
        with self.lock:
            return {"status": "mfa", "sent_to": self._send_code("email" if method == "email" else "app")}

    def submit_code(self, code: str) -> Dict[str, Any]:
        code = re.sub(r"[^0-9]", "", code or "")
        if not code:
            raise TapoError("Masukkan kode verifikasi.")
        with self.lock:
            p = self._pending_valid()
            if not p:
                raise TapoError("Sesi verifikasi sudah habis. Silakan masuk lagi.")
            bodies = [
                {"appType": APP_TYPE, "cloudUserName": p["email"], "code": code,
                 "MFAProcessId": p["process_id"], "MFAType": p["mfa_type"],
                 "terminalUUID": self.terminal_uuid, "terminalName": "KONTIVA Server",
                 "refreshTokenNeeded": True, "terminalBindEnabled": True},
                {"appType": APP_TYPE, "cloudUserName": p["email"], "code": code,
                 "MFAProcessId": p["process_id"], "MFAType": p["mfa_type"], "terminalBindEnabled": True},
            ]
            last: Dict[str, Any] = {}
            for body in bodies:
                _, data = self._post_signed("/api/v2/account/checkMFACodeAndLogin", body)
                result = data.get("result") or {}
                if result.get("token"):
                    email = p["email"]
                    self._finish_login(email, result)
                    return {"status": "ok"}
                last = data
            raise TapoError(_mfa_error_message(last))

    def _pending_valid(self) -> Optional[Dict[str, Any]]:
        p = self._pending
        if p and p["expires"] < time.time():
            self._pending = None
            return None
        return p

    def _finish_login(self, email: str, result: Dict[str, Any]) -> None:
        self._pending = None          # password dibuang
        self.email = email
        self.token = result["token"]
        self.refresh_token = result.get("refreshToken", "") or ""
        self.linked_at = int(time.time())
        self.last_refresh = int(time.time())
        self.last_error = ""
        self._discover_services()
        self._save()
        log(f"akun Tapo tertaut: {_mask_email(email)}")

    def _discover_services(self) -> None:
        """Cari server aplikasi & relay sesuai region akun (fallback: ap-southeast-1)."""
        path = "/api/v2/common/getAppServiceUrl"
        ids = ["cipc.api.cloud", "nbu.iot-app-server.app-v2"]
        body = json.dumps({"serviceIds": ids}).encode()
        try:
            r = self.http.post(
                self.account_base + path, data=body, headers=_sign(path, body), timeout=20,
                params={"appName": APP_TYPE, "appVer": APP_VERSION, "netType": "wifi",
                        "termID": self.terminal_uuid, "ospf": "Android 15", "brand": "TPLINK",
                        "locale": "en_US", "token": self.token},
            )
            urls = ((_json(r).get("result") or {}).get("serviceUrls") or {})
        except requests.RequestException:
            urls = {}
        cipc = _host_of(urls.get("cipc.api.cloud", ""))
        app = _host_of(urls.get("nbu.iot-app-server.app-v2", ""))
        if cipc:
            self.cipc_host = cipc
        if app:
            self.app_server = app

    def logout(self) -> None:
        with self.lock:
            self.email = self.token = self.refresh_token = ""
            self._pending = None
            self.linked_at = self.last_refresh = 0
            self.last_error = ""
            try:
                os.remove(self.state_file)
            except OSError:
                pass
            log("akun Tapo dilepas")

    # -- token --------------------------------------------------------------
    def refresh(self) -> bool:
        with self.lock:
            if not self.refresh_token:
                return False
            body = json.dumps({"method": "refreshToken", "params": {
                "appType": APP_TYPE, "refreshToken": self.refresh_token, "terminalUUID": self.terminal_uuid}}).encode()
            try:
                r = self.http.post(self.account_base + "/", data=body, timeout=20,
                                   headers={"Content-Type": "application/json; charset=UTF-8"})
            except requests.RequestException as e:
                self.last_error = f"Gagal memperbarui sesi Tapo: {type(e).__name__}"
                return False
            result = _json(r).get("result") or {}
            if not result.get("token"):
                self.last_error = "Sesi akun Tapo berakhir. Hubungkan ulang akun Tapo."
                log(f"refresh token gagal (http {r.status_code})")
                return False
            self.token = result["token"]
            if result.get("refreshToken"):
                self.refresh_token = result["refreshToken"]
            self.last_refresh = int(time.time())
            self.last_error = ""
            self._save()
            return True

    def _cloud_headers(self) -> Dict[str, str]:
        return {
            "Authorization": "ut|" + self.token,
            "app-cid": f"app:{APP_TYPE}:{self.terminal_uuid}",
            "x-app-name": APP_TYPE, "x-app-version": APP_VERSION,
            "x-term-id": self.terminal_uuid, "x-ospf": "Android 15",
            "x-net-type": "wifi", "x-strict": "0", "x-locale": "en_US",
            "Content-Type": "application/json; charset=UTF-8",
            "User-Agent": f"TP-Link_Tapo_Android/{APP_VERSION}(kontiva;Android 15)",
        }

    def _authed(self, fn):
        """Jalankan fn(); bila token ditolak (401), perbarui token sekali lalu ulangi."""
        if not self.linked:
            raise NeedRelogin("Akun Tapo belum dihubungkan.")
        try:
            return fn()
        except NeedRelogin:
            if self.refresh():
                return fn()
            raise

    # -- kamera -------------------------------------------------------------
    def cameras(self) -> List[Dict[str, Any]]:
        def do() -> List[Dict[str, Any]]:
            r = self.http.get(f"https://{self.app_server}/v2/things", headers=self._cloud_headers(), timeout=20)
            if r.status_code == 401:
                raise NeedRelogin("Sesi akun Tapo berakhir. Hubungkan ulang akun Tapo.")
            if r.status_code >= 400:
                raise TapoError(f"Cloud Tapo menolak permintaan daftar kamera (HTTP {r.status_code}).")
            out = []
            for d in _json(r).get("data") or []:
                if d.get("deviceType") != "SMART.IPCAMERA":
                    continue
                out.append({
                    "device_id": d.get("thingName", ""),
                    "name": _decode_nickname(d.get("nickname", ""), d.get("deviceName", "") or d.get("model", "Kamera Tapo")),
                    "model": d.get("model", ""),
                })
            return [c for c in out if DEVICE_ID_RE.match(c["device_id"])]
        with self.lock:
            return self._authed(do)

    def request_relay(self, device_id: str, resolution: str) -> Dict[str, str]:
        def do() -> Dict[str, str]:
            body = json.dumps({
                "cloudType": 2,
                "customParams": '{"audio_config":{"encode_type":"G711ulaw","sample_rate":"16"}}',
                "dataTimeoutCount": 0, "deviceId": device_id, "deviceType": "SMART.IPCAMERA",
                "playerId": self.terminal_uuid, "preConnection": 0, "resolution": resolution,
                "rootCaVer": "1", "streamType": 0, "trackId": f"preview-{device_id}",
            }).encode()
            headers = {
                "Authorization": self.token, "X-Client-Id": self.terminal_uuid,
                "X-Source": "tapo-app", "X-Brand": "TPLINK", "X-Ca-Type": "cloud-self",
                "X-Request-Signature": uuid.uuid4().hex[:10],
                "Content-Type": "application/json; charset=UTF-8",
                "User-Agent": f"Tapo_APP/kontiva/{APP_VERSION}_Android/Android 15",
            }
            r = self.http.post(f"https://{self.cipc_host}/v2/relay/request", data=body, headers=headers, timeout=20)
            if r.status_code == 401:
                raise NeedRelogin("Sesi akun Tapo berakhir. Hubungkan ulang akun Tapo.")
            data = _json(r)
            if r.status_code != 200 or int(data.get("errorCode", data.get("error_code", 0)) or 0) != 0:
                raise TapoError(f"Kamera tidak bisa dihubungi lewat cloud Tapo (kode {data.get('errorCode', r.status_code)}). "
                                "Pastikan kamera menyala & online di aplikasi Tapo.")
            res = data.get("result") or {}
            if not res.get("relayUrl") or not res.get("relayToken"):
                raise TapoError("Cloud Tapo tidak memberi jalur relay untuk kamera ini.")
            return {k: str(res.get(k, "") or "") for k in ("relayUrl", "relayToken", "relayIp", "elbCookie", "sessionToken")}
        with self.lock:
            return self._authed(do)


# ---------------------------------------------------------------------------
# Relay video (MPEG-TS) dari kamera
# ---------------------------------------------------------------------------
def _client_part(body_obj: Dict[str, Any], extra: Optional[Dict[str, str]] = None) -> bytes:
    body = json.dumps(body_obj, separators=(",", ":")).encode()
    lines = [f"--{CLIENT_BOUNDARY}", "Content-Type: application/json", f"Content-Length: {len(body)}"]
    for k, v in (extra or {}).items():
        lines.append(f"{k}: {v}")
    return ("\r\n".join(lines) + "\r\n\r\n").encode() + body + b"\r\n"


class _Reader:
    """Pembaca buffer di atas socket TLS (baris & byte persis)."""

    def __init__(self, sock: ssl.SSLSocket):
        self.sock = sock
        self.buf = bytearray()

    def _fill(self) -> None:
        chunk = self.sock.recv(65536)
        if not chunk:
            raise ConnectionError("relay ditutup")
        self.buf += chunk

    def readline(self, limit: int = 65536) -> bytes:
        while True:
            i = self.buf.find(b"\n")
            if i >= 0:
                line = bytes(self.buf[: i + 1])
                del self.buf[: i + 1]
                return line
            if len(self.buf) > limit:
                raise ConnectionError("baris relay terlalu panjang")
            self._fill()

    def readexact(self, n: int) -> bytes:
        while len(self.buf) < n:
            self._fill()
        out = bytes(self.buf[:n])
        del self.buf[:n]
        return out


def _read_headers(rd: _Reader) -> Dict[str, str]:
    h: Dict[str, str] = {}
    while True:
        line = rd.readline().decode("latin-1").rstrip("\r\n")
        if line == "":
            return h
        if ":" in line:
            k, v = line.split(":", 1)
            h[k.strip().lower()] = v.strip()


def stream_camera(account: TapoAccount, device_id: str, resolution: str, write, stop: threading.Event) -> int:
    """Buka relay ke kamera dan panggil write(bytes_ts) untuk setiap potongan video.
    Berhenti saat stop di-set, klien putus (write melempar), atau relay putus. Mengembalikan byte terkirim."""
    relay = account.request_relay(device_id, resolution)
    u = urlparse(relay["relayUrl"])
    host = u.hostname or ""
    port = u.port or 443
    path = f"{u.path}?{u.query}" if u.query else u.path
    for v in (host, path, relay["relayToken"]):
        if "\r" in v or "\n" in v:
            raise TapoError("Parameter relay tidak valid.")

    raw = socket.create_connection((relay["relayIp"] or host, port), timeout=20)
    sock = _ssl_context().wrap_socket(raw, server_hostname=host)
    sock.settimeout(IDLE_TIMEOUT)
    send_lock = threading.Lock()

    def send(b: bytes) -> None:
        with send_lock:
            sock.sendall(b)

    head = [
        f"POST {path} HTTP/1.1",
        f"Host: {host}",
        f"User-Agent: Client=TP-Link_Tapo_Android Android {APP_VERSION}/1.3",
        "Accept: */*",
        "Keep-Relay: 3600",
        f"Content-Type: multipart/mixed;boundary={CLIENT_BOUNDARY}",
        "Content-Length: 9223372036854775807",
        f"X-token: {relay['relayToken']}",
        "X-Client-Model: kontiva",
        f"X-Client-UUID: {account.terminal_uuid}",
        f"X-Track-Id: preview-{device_id}",
        "X-Redirect-Times: 0",
        "X-Pull-Mode: 2",
        "X-Version: 2.0",
        "X-Arrive-Latency: 0",
    ]
    if relay.get("sessionToken") and relay["sessionToken"] != relay["relayToken"]:
        head.append(f"X-Client-SessionID: {relay['sessionToken']}")
    if relay.get("elbCookie"):
        head.append(f"Cookie: {relay['elbCookie']}")
    hb_stop = threading.Event()
    written = 0
    try:
        send(("\r\n".join(head) + "\r\n\r\n").encode())
        send(_client_part(
            {"type": "request", "seq": 1, "params": {"method": "get", "preview": {
                "channels": [0], "resolutions": [resolution], "audio": ["default"]}}},
            {"X-Data-Window-Size": "50"}))

        rd = _Reader(sock)
        status_line = rd.readline().decode("latin-1").strip()
        parts = status_line.split(" ", 2)
        if len(parts) < 2 or parts[1] != "200":
            raise TapoError(f"Relay Tapo menolak sambungan ({status_line[:60]}).")
        _read_headers(rd)

        def heartbeat() -> None:
            while not hb_stop.wait(HEARTBEAT_EVERY) and not stop.is_set():
                try:
                    send(_client_part({"type": "notification", "params": {"event_type": "heartbeat"}}))
                except OSError:
                    return
        threading.Thread(target=heartbeat, daemon=True).start()

        session_id = ""
        while not stop.is_set():
            # Lewati sampai batas part dari kamera
            while True:
                line = rd.readline()
                if DEVICE_BOUNDARY in line:
                    if line.rstrip().endswith(DEVICE_BOUNDARY + b"--"):
                        return written    # akhir stream
                    break
            hdr = _read_headers(rd)
            try:
                clen = int(hdr.get("content-length", "-1"))
            except ValueError:
                clen = -1
            if clen < 0 or clen > MAX_PART:
                raise ConnectionError(f"panjang part tidak valid: {clen}")
            payload = rd.readexact(clen) if clen else b""
            if hdr.get("x-session-id"):
                session_id = hdr["x-session-id"]
            ctype = hdr.get("content-type", "")
            if "video/mp2t" in ctype and payload:
                write(payload)
                written += len(payload)
                seq = hdr.get("x-data-sequence", "")
                if session_id and seq.isdigit() and int(seq) % 25 == 0:
                    send(_client_part({"type": "notification", "params": {"event_type": "stream_sequence"}},
                                      {"X-Data-Received": seq, "X-Session-Id": session_id}))
            elif "application/json" in ctype and payload:
                try:
                    msg = json.loads(payload.decode("utf-8", "replace"))
                except ValueError:
                    continue
                params = msg.get("params") if isinstance(msg, dict) else None
                if isinstance(params, dict):
                    if params.get("session_id"):
                        session_id = str(params["session_id"])
                    code = params.get("error_code", 0)
                    if msg.get("type") == "response" and isinstance(code, int) and code != 0:
                        raise TapoError(f"Kamera menolak live view (error_code {code}). "
                                        "Mungkin sedang dipakai terlalu banyak penonton.")
        return written
    finally:
        hb_stop.set()
        try:
            sock.close()
        except OSError:
            pass


# ---------------------------------------------------------------------------
# Server HTTP lokal
# ---------------------------------------------------------------------------
ACCOUNT: Optional[TapoAccount] = None
_active_streams: Dict[str, threading.Event] = {}
_streams_lock = threading.Lock()


class Handler(BaseHTTPRequestHandler):
    server_version = "KontivaTapoBridge/1.0"
    protocol_version = "HTTP/1.0"

    def log_message(self, fmt, *args):  # tanpa log akses (URL stream berisi kunci)
        return

    def _key_ok(self, query: Dict[str, List[str]]) -> bool:
        given = self.headers.get("X-Bridge-Key", "") or (query.get("k") or [""])[0]
        return bool(BRIDGE_KEY) and hmac.compare_digest(given, BRIDGE_KEY)

    def _send_json(self, code: int, obj: Dict[str, Any]) -> None:
        body = json.dumps(obj).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(body)

    def _body(self) -> Dict[str, Any]:
        n = int(self.headers.get("Content-Length") or 0)
        if n <= 0 or n > 65536:
            return {}
        try:
            d = json.loads(self.rfile.read(n).decode("utf-8"))
            return d if isinstance(d, dict) else {}
        except (ValueError, UnicodeDecodeError):
            return {}

    def _guard(self):
        u = urlparse(self.path)
        q = parse_qs(u.query)
        if not self._key_ok(q):
            self._send_json(403, {"ok": False, "message": "forbidden"})
            return None, None
        return u, q

    def do_GET(self):
        u, q = self._guard()
        if u is None:
            return
        try:
            if u.path == "/status":
                self._send_json(200, {"ok": True, **ACCOUNT.status()})
            elif u.path == "/cameras":
                self._send_json(200, {"ok": True, "cameras": ACCOUNT.cameras()})
            elif u.path.startswith("/stream/") and u.path.endswith(".ts"):
                self._stream(u.path[len("/stream/"):-3], (q.get("res") or ["VGA"])[0])
            else:
                self._send_json(404, {"ok": False, "message": "not found"})
        except NeedRelogin as e:
            self._send_json(401, {"ok": False, "relogin": True, "message": str(e)})
        except TapoError as e:
            self._send_json(400, {"ok": False, "message": str(e)})
        except (requests.RequestException, OSError) as e:
            self._send_json(502, {"ok": False, "message": f"Cloud Tapo tidak dapat dihubungi ({type(e).__name__})."})

    def do_POST(self):
        u, _ = self._guard()
        if u is None:
            return
        b = self._body()
        try:
            if u.path == "/login":
                self._send_json(200, {"ok": True, **ACCOUNT.login(str(b.get("email", "")), str(b.get("password", "")))})
            elif u.path == "/mfa":
                self._send_json(200, {"ok": True, **ACCOUNT.submit_code(str(b.get("code", "")))})
            elif u.path == "/mfa/resend":
                self._send_json(200, {"ok": True, **ACCOUNT.resend_code(str(b.get("method", "app")))})
            elif u.path == "/logout":
                ACCOUNT.logout()
                with _streams_lock:
                    for ev in _active_streams.values():
                        ev.set()
                self._send_json(200, {"ok": True})
            else:
                self._send_json(404, {"ok": False, "message": "not found"})
        except TapoError as e:
            self._send_json(400, {"ok": False, "message": str(e)})
        except requests.RequestException as e:
            self._send_json(502, {"ok": False, "message": f"Cloud Tapo tidak dapat dihubungi ({type(e).__name__})."})

    def _stream(self, device_id: str, res: str) -> None:
        if not DEVICE_ID_RE.match(device_id):
            self._send_json(400, {"ok": False, "message": "device_id tidak valid"})
            return
        res = "HD" if res.upper() == "HD" else "VGA"
        stop = threading.Event()
        with _streams_lock:
            old = _active_streams.get(device_id)
            if old:
                old.set()                       # satu penarik per kamera: yang lama dihentikan
            _active_streams[device_id] = stop
        started = [False]

        def write(chunk: bytes) -> None:
            if not started[0]:
                self.send_response(200)
                self.send_header("Content-Type", "video/mp2t")
                self.send_header("Cache-Control", "no-store")
                self.end_headers()
                started[0] = True
                ACCOUNT.last_error = ""
                log(f"stream {device_id[-6:]} mulai ({res})")
            self.wfile.write(chunk)

        t0 = time.time()
        try:
            n = stream_camera(ACCOUNT, device_id, res, write, stop)
            log(f"stream {device_id[-6:]} selesai: {n // 1024} KB dalam {int(time.time() - t0)} dtk")
        except (BrokenPipeError, ConnectionResetError):
            pass                                  # worker menutup sambungan
        except Exception as e:                    # noqa: BLE001 — laporkan ke klien bila belum mulai
            ACCOUNT.last_error = str(e) if isinstance(e, TapoError) else f"Relay terputus: {type(e).__name__}"
            log(f"stream {device_id[-6:]} berhenti: {ACCOUNT.last_error}")
            if not started[0]:
                code = 401 if isinstance(e, NeedRelogin) else 502
                try:
                    self._send_json(code, {"ok": False, "message": ACCOUNT.last_error})
                except OSError:
                    pass
        finally:
            with _streams_lock:
                if _active_streams.get(device_id) is stop:
                    del _active_streams[device_id]


def _refresh_loop() -> None:
    while True:
        time.sleep(60)
        try:
            if ACCOUNT.linked and time.time() - ACCOUNT.last_refresh > REFRESH_EVERY:
                ACCOUNT.refresh()
        except Exception as e:  # noqa: BLE001
            log(f"refresh error: {type(e).__name__}")


# ---------------------------------------------------------------------------
# Utilitas
# ---------------------------------------------------------------------------
def _host_of(url: str) -> str:
    if not url:
        return ""
    if "://" not in url:
        url = "https://" + url
    h = urlparse(url).hostname or ""
    return h if h.endswith(".tplinkcloud.com") else ""


def _decode_nickname(b64: str, fallback: str) -> str:
    try:
        dec = base64.b64decode(b64).decode("utf-8", "replace").strip()
        if dec:
            return dec[:100]
    except Exception:  # noqa: BLE001
        pass
    return (fallback or "Kamera Tapo")[:100]


def _mask_email(email: str) -> str:
    if "@" not in email:
        return email[:2] + "***"
    user, dom = email.split("@", 1)
    return (user[:2] + "***@" + dom) if len(user) > 2 else (user[:1] + "***@" + dom)


def _login_error_message(data: Dict[str, Any]) -> str:
    code = data.get("error_code", (data.get("result") or {}).get("errorCode"))
    msg = str(data.get("msg") or data.get("message") or "")
    if code in (-20600, -20601, -20615, -20661) or "password" in msg.lower() or "incorrect" in msg.lower():
        return "Email atau password akun Tapo salah."
    if code in (-20675, -20676) or "lock" in msg.lower():
        return "Akun Tapo terkunci sementara karena terlalu banyak percobaan. Coba lagi nanti."
    return f"Login akun Tapo gagal (kode {code}). Periksa email & password, lalu coba lagi."


def _mfa_error_message(data: Dict[str, Any]) -> str:
    code = data.get("error_code")
    return f"Kode verifikasi salah atau kedaluwarsa (kode {code}). Coba lagi atau kirim ulang kode."


def main() -> None:
    global ACCOUNT
    if not BRIDGE_KEY or len(BRIDGE_KEY) < 24:
        log("TAPO_BRIDGE_KEY belum diset (min. 24 karakter) — berhenti.")
        sys.exit(1)
    ACCOUNT = TapoAccount(STATE_FILE)
    threading.Thread(target=_refresh_loop, daemon=True).start()
    srv = ThreadingHTTPServer((BIND_HOST, BIND_PORT), Handler)
    srv.daemon_threads = True
    log(f"berjalan di http://{BIND_HOST}:{BIND_PORT} (akun tertaut: {'ya' if ACCOUNT.linked else 'belum'})")
    srv.serve_forever()


if __name__ == "__main__":
    main()
