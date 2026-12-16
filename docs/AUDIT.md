# AUDIT KONTIVA — Fase 0

Tanggal: 2026-11-25 · Branch kerja: `feat/roles-redesign` (dari `raka`)
Checkpoint commit: `cb6a15e checkpoint: kondisi sebelum rapih-rapih`
Backup DB: `/Users/karim/Tugas/Capstone/_kontiva_backup/kontiva_db_20261125_194140.sql` (di luar web root)

## 1. Stack & Lingkungan
- PHP 8.4.1 (Herd Lite), `php -S 127.0.0.1:8000 router.php` ✔ jalan.
- MySQL live `127.0.0.1/analisa_pengunjung` (driver=mysql). Fallback SQLite di `config/database.php`; file `database/analisa_pengunjung.sqlite` masih ter-track git (tidak dipakai saat MySQL hidup).
- Composer 2.8.3 ✔ · `dompdf/dompdf ^3.1` sudah ter-install di `vendor/` tapi **belum dipakai sama sekali**.
- Frontend: Tailwind CDN, Chart.js 4.4, Lucide icons, `assets/css/kontiva.css` (design token lengkap sudah ada), Plus Jakarta Sans + Inter.
- Migration: `001_add_rbac_columns.sql` (applied), `002_new_tables.sql` (applied).

## 2. Struktur Tabel Aktual
users(id,email,username,password_hash,full_name,nama_lengkap,role ENUM owner/developer,is_active,created_at,last_login) — 2 baris
cameras(id,name,location,source_type,source_uri,resolution_*,fps,line_coords,confidence_threshold,model_versi,is_active,created_at) — 2
counting_events(id,camera_id,session_id,event_timestamp,direction,count_value,track_id,confidence,source_mode,metadata_json,created_at) — 0
system_logs(level,message,source,created_at) — 0 (legacy)
log_sistem(timestamp,level ENUM,sumber ENUM,pesan) — 1
heartbeat_sistem(id_kamera,timestamp,status_stream ENUM,fps,latency_ms,cpu_percent,ram_percent,total_frame_diproses) — 0
login_attempts, app_settings(19) ✔
**Tidak ada `log_pengunjung`** — spesifikasi menyebut nama itu; realitanya `counting_events` (dipakai vision/worker.py, semua halaman). Keputusan: pakai `counting_events`, jangan bikin tabel kembar.

## 3. Auth & RBAC (sudah dibangun, sebagian tersambung)
`includes/auth.php` ✔ lengkap: `require_login`, `require_role`, `require_cv_api_key`, `e()`, `csrf_token/field/validate`, `check_rate_limit` (5/10min), `record_login_attempt`, `get_client_ip`, `json_response`, session hardening (httponly/samesite/strict/idle 2 jam).
`login.php` ✔ kartu role Owner/Developer, validasi role==akun, rate limit, redirect per role. **CSRF token dicetak tapi tidak divalidasi.**
`register.php` ✔ invite code `.env` + hash_equals, validasi per field, strength meter.
`logout.php` ✔ · `403.php` ✔ · `database/seed_users.php` ✔ (developer/Owner@2024! — terverifikasi `password_verify` OK).

### Lubang RBAC (P0)
| File | Guard sekarang | Seharusnya |
|---|---|---|
| `api/settings.php` | **NONE** | developer + CSRF ← POST tanpa login berhasil ubah setting (terbukti) |
| `api/stream_control.php` | **NONE** | developer (POST stop stream berhasil tanpa login) |
| `api/cameras.php` | **NONE** | developer |
| `api/cctv_scanner.php` | **NONE** (`shell_exec arp -a`) | developer |
| `api/export_csv.php` / `export_excel.php` | **NONE** | login |
| `api/events.php` | NONE (dikirim script CV) | `require_cv_api_key()` |
| `cameras.php` | `require_login()` | `require_role('developer')` |
| `settings.php` | `require_login()` | developer (teknis) |
| `index/analytics/history/print_report` | `require_login()` | OK (owner+dev) |

`router.php` + `.htaccess` ✔ memblokir `.env`, config/, database/, includes/, docs/, samples/, vision/, vendor/, *.md/sql/log/sqlite — terverifikasi 403.

## 4. Bug Fatal
1. **`__()` undefined** di `index.php:72`, `analytics.php`, `history.php`, `system.php`, `settings.php` → HTTP 200 tapi body mati "Fatal error". Akar: `config/lang.php` hanya di-include oleh `cameras.php`, bukan `includes/header.php`. Fix di header (satu titik).
2. `api/export_csv.php:62` → `Deprecated: fputcsv() $escape` bocor ke output CSV (korup file).
3. `system.php` baca tabel legacy `system_logs` (0 baris) bukan `log_sistem`; tidak ada kartu heartbeat/FPS/CPU/RAM, tidak ada auto-refresh → halaman Developer inti kosong.
4. Sidebar owner menuju `api/export_pdf.php` — **file tidak ada** (404).
5. `print_report.php` masih HTML print, bukan PDF (dompdf tersedia).

## 5. Vision
`vision/worker.py` kirim event ke `api/events.php` via `event_dispatcher.py` — **tanpa X-API-Key**, tanpa heartbeat, tanpa retry-log ke server. `worker_php.py` baca kamera dari **SQLite** (padahal prod MySQL). Tidak ada `requirements.txt`.
Header komentar `vision/cli.py` menyebut `/api/v1` (endpoint FastAPI lama, sudah tidak ada).

## 6. Inventaris Fitur
| Fitur | File | Status | Catatan |
|---|---|---|---|
| Login + pilih role | login.php | SELESAI & BERFUNGSI | CSRF belum divalidasi |
| Register + kode undangan | register.php | SELESAI & BERFUNGSI | |
| Logout | logout.php | SELESAI & BERFUNGSI | |
| Seed akun | database/seed_users.php | SELESAI & BERFUNGSI | |
| RBAC endpoint | api/* | RUSAK | 6 endpoint tanpa guard (P0) |
| 403 page | 403.php | SELESAI & BERFUNGSI | |
| Dashboard ringkasan | index.php, api/dashboard.php | RUSAK | fatal `__()` |
| Pola keramaian | analytics.php, api/analytics.php | RUSAK | fatal `__()`; belum ada heatmap hari×jam + insight |
| Riwayat | history.php | RUSAK | fatal `__()`; filter 7/30/kustom belum ada |
| Ekspor CSV | api/export_csv.php | RUSAK | warning fputcsv + tanpa auth |
| Ekspor Excel | api/export_excel.php | SELESAI & BERFUNGSI | tanpa auth |
| Ekspor PDF | api/export_pdf.php | BELUM ADA | dompdf terpasang, sidebar sudah menaut |
| Print laporan | print_report.php | SELESAI & BERFUNGSI | HTML, tetap dipertahankan |
| Status sistem | system.php, api/dev_health.php | SETENGAH JADI | dev_health API siap, halaman tidak memakainya |
| Log sistem | logs.php, api/dev_logs.php | SELESAI & BERFUNGSI | |
| Kelola akun | users.php, api/dev_users.php | SELESAI & BERFUNGSI | |
| Kamera & garis | cameras.php, api/cameras.php | SELESAI & BERFUNGSI | tanpa auth (P0) |
| Pengaturan | settings.php, api/settings.php | RUSAK | fatal `__()` + tanpa auth/CSRF |
| Kontrol stream | api/stream_control.php | SELESAI & BERFUNGSI | tanpa auth (P0) |
| Profil akun | profile.php | SELESAI & BERFUNGSI | |
| Terima data vision | api/events.php | SELESAI & BERFUNGSI | tanpa API key |
| Heartbeat CV | api/cv_heartbeat.php | SELESAI & BERFUNGSI | skrip Python belum mengirim |
| CV log | api/cv_log.php | SELESAI & BERFUNGSI | skrip Python belum mengirim |
| CSRF | includes/auth.php | SETENGAH JADI | dipakai register/users/api-settings; tidak di login, api/cameras, api/stream_control |
| Proteksi file sensitif | router.php, .htaccess | SELESAI & BERFUNGSI | |
| Data dummy | — | BELUM ADA | |
| Smoke test RBAC | — | BELUM ADA | |
| UI token/komponen | assets/css/kontiva.css | SELESAI & BERFUNGSI | bug kartu dashboard masih ada |
| requirements.txt vision | — | BELUM ADA | |

## 7. File mati / kandidat dibuang (MENUNGGU PERSETUJUAN)
- `database/init_full_schema.php` — duplikat schema untuk SQLite, tidak dipanggil siapa pun.
- `database/schema_mysql.sql` — tidak dirujuk (migration yang dipakai).
- `docs/PHASE_4_VERIFICATION_REPORT.md` — artefak stack lama (PostgreSQL/FastAPI/React), menyesatkan.
- `database/analisa_pengunjung.sqlite` — ter-track git, tidak dipakai saat MySQL hidup, dan berisi data lama.
- `config/settings.php` — shim 13 baris, dipakai beberapa file; **dipertahankan**.
- `includes/auth_check.php` — shim kompatibilitas; **dipertahankan**.

## 8. Rekonsiliasi vs Spesifikasi
- Sudah sesuai, tidak dikerjakan ulang: login pilih role, register+invite, logout, RBAC helper, 403, router/.htaccess, session hardening, kamera+garis, kelola akun, log sistem, token design, viz chart.
- Perlu diperbaiki: guard 6 endpoint, fatal `__()`, fputcsv, system.php pakai dev_health.
- Perlu dilengkapi: heatmap+insight, filter riwayat 7/30/kustom, PDF dompdf, split settings owner/teknis, CSRF login, vision heartbeat+API key+requirements, seed_demo, smoke test, perbaikan kartu dashboard.
- Belum ada: data dummy, smoke test.
