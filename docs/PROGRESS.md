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

## Fase 4b — Update akses 3 role + laporan PDF (SELESAI)

Matriks akses final (label UI):

| Halaman / endpoint | Owner | Admin (kasir) | Tim IT (developer) |
|---|---|---|---|
| Dashboard (`index.php`, `api/dashboard.php`) | ya | ya | ya |
| Riwayat pengunjung (`history.php`) | ya | ya | ya |
| Profil (`profile.php`) | ya | ya | ya |
| Pola Keramaian (`analytics.php`, `api/analytics.php`) | ya | 403 | ya |
| Laporan PDF (`api/export_pdf.php`) | ya | 403 | ya |
| CSV / Excel (`api/export_csv.php`, `api/export_excel.php`) | ya | ya | ya |
| Kamera & garis, Pengaturan, Kelola Akun, Status Sistem, Log (`cameras/settings/users/system/logs`) | 403 | 403 | ya |
| `api/stream_control.php` GET (status CCTV) | ya | ya | ya |
| `api/stream_control.php` POST (start/stop/reset) | 403 | 403 | ya |
| `api/events.php` POST | wajib `X-API-Key` (worker CV) |

Perubahan:
- Role `kasir` ditambahkan ke ENUM `users.role` (`database/migrations/003_add_kasir_role.sql`, sudah dijalankan).
- `role_label()`: owner→Owner, kasir→Admin, developer→Tim IT. Badge CSS `.k-role-badge--kasir` ditambahkan.
- Endpoint lama yang tanpa guard (export CSV/Excel, stream_control, events) sekarang wajib login / API key.
- `includes/auth_check.php` jadi shim → semua halaman yang memakainya otomatis developer-only.
- `api/dev_users.php` bisa ganti role ke 3 nilai; tombol di `users.php` siklus kasir→owner→developer.
- `KASIR_INVITE_CODE` ditambahkan ke `.env` + `.env.example`.
- `history.php`: filter rentang tanggal (`from`/`to`) + tombol PDF hanya owner/Tim IT; Excel & CSV untuk semua role dan ikut filter tanggal.
- `api/export_pdf.php` baru (dompdf): A4 potret, header/footer tetap, 3 kartu konteks, 4 KPI, rekap harian, jam tersibuk, catatan privasi UU PDP, blok tanda tangan, nomor halaman via `page_text`.
- `index.php`: tombol "Atur Garis Virtual" hanya tampil untuk Tim IT (tujuan tautannya 403 untuk role lain).

Verifikasi (server lokal :8123, data uji sementara lalu dihapus):
- `scripts/_check_access.php` (sudah dihapus) → 48/48 kombinasi role×endpoint sesuai, "SEMUA SESUAI".
- PDF ter-render 200 `application/pdf`, 1 halaman, diperiksa visual: tidak ada tumpang tindih, nama penanda tangan tidak menempel garis, footer "Halaman 1 / 1".

Catatan terbuka:
- `vendor/dompdf` sudah ter-track git (327 file) — konsisten dengan keputusan sebelumnya, tidak diubah.
- Akun uji (`own.test`, `kasir.test`) & event `source_mode='test'` sudah dihapus dari DB.
- Password akun `developer` dipulihkan ke hash asli setelah pengujian.

## Fase 5 — Pendaftaran akun disederhanakan (SELESAI)

- `register.php` ditulis ulang: hanya **email + password** (+ ulangi password). Tanpa kode undangan, tanpa nama lengkap/username/role.
- Role akun baru otomatis `kasir` (label Admin); Owner/Tim IT menyesuaikan lewat Kelola Akun.
- `OWNER_INVITE_CODE`, `KASIR_INVITE_CODE`, `DEVELOPER_INVITE_CODE` dihapus dari `.env` dan `.env.example` (tidak ada lagi pemakaian di kode).
- Data lanjutan (nama lengkap, foto, password) diisi user di menu Profil — sudah ada sebelumnya, tidak diubah.

Verifikasi (server :8124, data uji lalu dihapus):
- Daftar `uji.reg@kontiva.test` → 200 "Akun Berhasil Dibuat"; baris DB: role=kasir, is_active=1, username/full_name kosong.
- Email duplikat → "Email sudah terdaftar"; password `abc` → "Password minimal 8 karakter".
- Login akun baru (role Admin) → 302, `profile.php` 200, email tampil, form Nama Lengkap + Simpan tersedia.
- Akun uji dihapus dari DB setelah verifikasi.

## Fase 6 — Pemilihan role saat daftar + rapikan teks login (SELESAI)

- `login.php`: subjudul di bawah nama role (Data & laporan / Pantau CCTV / Sistem) dihapus; link "Daftar dengan kode undangan" → "Daftar akun baru".
- `register.php`: kartu pilih peran (Owner / Admin / Tim IT, default Admin) sebelum field email; role yang dipilih disimpan ke DB (divalidasi whitelist 3 nilai, selain itu "Peran tidak valid").
- Panel kiri (coklat) login & register disamakan lebarnya: 420px.
- Percobaan role di luar whitelist ditolak, tidak tersimpan.

Verifikasi (server :8125, akun uji dihapus setelahnya):
- Daftar role=developer → tersimpan `developer`; role=owner → `owner`; role=hacker → "Peran tidak valid", tidak masuk DB.
- `/login.php` 200 tanpa teks "Data & laporan"/"Pantau CCTV"/"Sistem", link "Daftar akun baru" muncul.
- `/register.php` 200 memuat 3 radio role, default `kasir` tercentang, panel `w-[420px]`.

Catatan: repo ternyata sedang di branch `raka` dengan konflik merge `login.php` (stash pop). Perubahan ini dikerjakan di branch `feat/roles-redesign`; konflik di branch `raka` dibiarkan (backup di `/tmp/kontiva-rescue/login.conflicted.php`).

## Fase 7 — Konsolidasi branch + logo restoran (SELESAI)

- Branch `feat/roles-redesign` sudah di-fast-forward ke `raka` lalu dihapus; semua commit (RBAC 3 role, PDF, form daftar, role saat daftar) sekarang di branch `raka`.
- Logo "Ayam Bang Jungko" yang di-upload rekan (`assets/uploads/logo_1792546044.jpg`) dipakai di login, sidebar, dan print report.
- Emoji 🍗 dihapus dari seluruh kode; fallback memakai ikon Lucide `utensils-crossed`.
- `app_settings.restaurant_logo` diarahkan ke file logo tersebut.

Catatan: file logo belum ter-commit sebagai data; yang di-commit hanya kode + nilai setting di DB.

## Fase 8 — Polish UI/UX (hapus kesan AI slop) (SELESAI)

Akar masalah: `assets/css/kontiva.css` punya token desain, tapi halaman memakai palet Tailwind mentah (6 hue untuk 4 titik data, 3 radius per halaman, kontras gagal AA).

Yang diubah:
- Token kontras: `--k-primary #C2410C`, `--k-success #237A33`, `--k-danger #C92A2A`, `--k-warning #B45309`, `--k-crowd-*` digelapkan. Semua pasangan teks lolos 4.5:1.
- `.fld` + `.role-card` (login & register): satu gaya input, focus ring `rgba(194,65,12,.14)`, role card satu sinyal state border 1px (tanpa layout shift, tanpa warna biru khusus developer).
- Gradient + blob dekoratif di panel kiri login/register dihapus -> solid `--sidebar-bg`. Logo asli dipakai, fallback ikon Lucide.
- Dashboard: 4 kartu Tailwind -> `.k-stat`; ikon seksi `.k-section-icon` satu warna; label IN/OUT pakai `--k-success`/`--k-text-muted`; warna chart ikut token.
- 21 kartu `bg-white rounded-2xl border ... shadow-sm` -> `.k-card` / `.k-card--lg`; modal `shadow-2xl` -> `.k-modal`.
- `shadow-xl`, `rounded-3xl`, `transition-all`, `backdrop-blur` di modal, `animate-in` dihapus/diganti transition properti spesifik.
- `transition-all` -> `transition`/`transition-colors`; `font-variant-numeric: tabular-nums` untuk angka dinamis; `text-wrap: balance` heading; `outline: 1px oklch(0 0 0 / .08)` pada gambar.

Verifikasi: `php -l` bersih semua file; curl 8 halaman 200 (login/register 302 saat sudah login); 0 elemen `rounded-3xl|shadow-xl|shadow-2xl|transition-all` di HTML render; kontras dihitung ulang (primary 5.18:1, white-on-primary 5.18:1, muted 6.25:1).

## Fase 9 — Laporan PDF & pratinjau cetak: hapus catatan + tanda tangan (SELESAI)

Permintaan: orang yang melintasi garis memang terekam datanya, jadi klaim "tidak ada rekaman" di laporan tidak dipakai; tanda tangan owner juga berlebihan.

- `api/export_pdf.php`: section **Catatan** (blok privasi) dan tabel tanda tangan (`Mengetahui,` + nama + peran) dihapus; CSS `.sign` ikut dihapus. Footer tetap ada tapi netral: "Data agregat KONTIVA · Ayam Bang Jungko".
- `print_report.php`: blok catatan privasi + kolom tanda tangan dihapus utuh (sekaligus menghilangkan nama peran hardcoded "Operasional Ayam Bang Jungko").
- Isi laporan lain tidak berubah: header, meta, KPI, rekap harian, jam tersibuk.

Verifikasi: `php -l` dua file bersih; render Dompdf lewat CLI (probe) → PDF 1 halaman, HTML berakhir di section "Jam Tersibuk", tanpa `Catatan`/`Mengetahui`/`Privasi`/`class="sign"`; render `print_report.php` via CLI → tanpa `Catatan Privasi`/`Mengetahui`, judul & tabel tetap ada.

## Fase 10 — Pendaftaran mandiri ditutup (SELESAI)

Tiga akun operasional sudah dibuat lewat Kelola Akun, jadi pendaftaran publik tidak dipakai lagi.

- `register.php`: guard di atas pemrosesan POST — kalau `REGISTER_OPEN` bukan `1`, redirect ke `/login.php?pesan=registrasi_tutup`. Tidak ada baris user yang bisa dibuat lewat jalur ini.
- `login.php`: pesan `registrasi_tutup` ditambahkan; tautan "Belum punya akun? Daftar" hanya tampil saat `REGISTER_OPEN=1`.
- `.env` / `.env.example`: `REGISTER_OPEN=0` (default produksi). Set `1` untuk membuka lagi saat development.
- Akun baru dibuat lewat **Kelola Akun** (lihat Fase 11).
- Uji: GET `/register.php` → 302 ke login; POST langsung (tanpa CSRF, role developer) → 302 dan jumlah user tetap 3; `REGISTER_OPEN=1` → halaman daftar 200 dengan 3 radio peran dan tautan Daftar muncul lagi; `tests/ui_smoke.sh` + 1 cek.

## Fase 11 — Buat akun dari Kelola Akun (SELESAI)

- `api/dev_users.php`: aksi baru `create_user` (developer only, CSRF): validasi email + role whitelist, tolak email duplikat (409), password sementara otomatis lewat `temp_password()` yang dipakai bersama `reset_password`. User baru: `id = usr-<hex>`, `full_name` dipotong 100 karakter, dicatat ke `log_sistem`.
- `users.php`: tombol header "Daftar akun baru" (dulu menuju `register.php` yang kini tertutup) diganti "Tambah akun" → modal berisi nama, email, peran; setelah sukses modal password sementara yang sudah ada dipakai untuk menampilkan password.
- Perbaikan bug kelas: `validate_csrf()` merotasi token setiap POST sukses tetapi halaman menyimpan token saat load, jadi aksi kedua dari halaman yang sama selalu 403. Sekarang token baru dikirim di header `X-CSRF-Token` (`includes/auth.php`) dan `apiPost()` di `users.php` menyimpannya (`CSRF_TOKEN` jadi `let`). Berlaku untuk semua aksi di Kelola Akun.
- Uji: modal buka/fokus; submit membuat user (daftar 3 → 4), modal password tampil, `password_verify()` terhadap password sementara = true; email duplikat → "Email sudah terdaftar"; role `superadmin` → "Role tidak valid"; email `bukan-email` → "Email tidak valid"; aksi beruntun (create → reset_password → toggle_active) semuanya sukses tanpa reload; data uji dihapus lagi (3 user asli tetap).
- `tests/ui_smoke.sh`: +3 cek.

## Masalah terbuka / perlu keputusan user
1. Boleh hapus file mati? (daftar di AUDIT §7)
2. `vendor/` (dompdf, ~35MB) di-commit atau .gitignore + `composer install` di deploy?
3. `database/analisa_pengunjung.sqlite` ter-track git — hapus dari repo?
