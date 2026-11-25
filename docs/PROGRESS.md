# PROGRESS KONTIVA

Branch kerja: `feat/roles-redesign`. Sesi baru: **baca `docs/AUDIT.md` + file ini dulu.**
Aturan: satu fase per sesi, `php -l` tiap edit PHP, uji di `php -S 127.0.0.1:8000 router.php`, commit tiap fase.

## Fase 0 — Pengaman + scan + rekonsiliasi ✅
- [x] branch `feat/roles-redesign` + checkpoint commit
- [x] backup DB → `/Users/karim/Tugas/Capstone/_kontiva_backup/`
- [x] `docs/AUDIT.md` lengkap
- [x] inventaris fitur + rekonsiliasi

## Fase 1 — Perbaikan sisa + keamanan dasar
- [ ] fix fatal `__()`: require `config/lang.php` di `includes/header.php` (bukan per halaman)
- [ ] guard RBAC: api/settings, api/stream_control, api/cameras, api/cctv_scanner, api/export_csv, api/export_excel → `require_login()`/`require_role('developer')` + CSRF mutasi
- [ ] api/events.php → `require_cv_api_key()`
- [ ] cameras.php & settings.php → `require_role('developer')`
- [ ] fix `fputcsv` escape (export_csv)
- [ ] CSRF validate di login.php
- [ ] hapus file mati (setelah user setuju): init_full_schema.php, schema_mysql.sql, PHASE_4 report, sqlite blob
- [ ] .gitignore: `*.sqlite`, `/vendor/`? (vendor perlu di-commit? belum diputuskan)

## Fase 2 — Auth & RBAC sisa
- [x] login pilih role, register+invite, logout, rate limit, 403, seed akun (sudah ada — hanya verifikasi)
- [ ] (sisa di Fase 1: proteksi endpoint)

## Fase 3 — Design tokens + layout + login/register + bug dashboard
- [ ] tokens sudah ada di kontiva.css; audit pemakaian
- [ ] bug kartu "Pengunjung Hari Ini" (pill menumpuk, label abu-abu)
- [ ] text "Belum Ada ..." terpotong
- [ ] grid `repeat(auto-fit,minmax(240px,1fr))`

## Fase 4 — Halaman Owner + PDF
- [ ] heatmap hari×jam + 3 jam tersibuk + insight kalimat
- [ ] riwayat: filter Hari ini/7/30/Kustom + total
- [ ] `api/export_pdf.php` dompdf (A4, ringkasan, tabel, footer)
- [ ] sidebar owner `api/export_pdf.php` (tautan sudah ada, file belum)
- [ ] settings.php: pisah non-teknis (owner) vs teknis (developer)

## Fase 5 — Halaman Developer + vision
- [ ] system.php memakai `api/dev_health.php` + auto-refresh 10–30s + Page Visibility
- [ ] vision: heartbeat 30s, X-API-Key, retry queue, `vision/requirements.txt`
- [ ] api/events.php pakai API key (Fase 1)

## Fase 6 — Polish + dummy + smoke test
- [ ] `database/seed_demo.php` (pola ramai 11–14 & 18–21, weekend lebih ramai)
- [ ] `tests/rbac_smoke_test.php`
- [ ] responsive/empty/skeleton/error state, aksesibilitas
- [ ] README + .env.example final

## Asumsi & keputusan
- Tabel log kunjungan = `counting_events` (spesifikasi menyebut `log_pengunjung`; tidak dibuat ulang).
- `config/settings.php` & `includes/auth_check.php` dipertahankan sebagai shim.
- Akun existing `developer` (Dev@2024!) & `owner` (Owner@2024!) dianggap developer/owner sesuai spesifikasi.
- Session `secure=false` (dev http); set true saat HTTPS.
- `.env` invite code default masih lemah → dicatat untuk go-live, tidak diubah (bukan nilai rahasia produksi).

## Masalah terbuka / perlu keputusan user
1. Boleh hapus file mati? (daftar di AUDIT §7)
2. `vendor/` (dompdf, ~35MB) di-commit atau .gitignore + `composer install` di deploy?
3. `database/analisa_pengunjung.sqlite` ter-track git — hapus dari repo?
