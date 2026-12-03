# PROGRESS UI — Redesign KONTIVA (anti "AI slop")

Sumber tugas: prompt redesign UI (fase UI-0 … UI-4). Logika auth/RBAC/API/vision tidak disentuh.

## UI-0 — SCAN (selesai)

### (a) CSS/JS & cara dimuat
- `assets/css/kontiva.css` — 633 baris, satu-satunya stylesheet: tokens + komponen + layout. Dimuat di `includes/header.php:105`, `login.php:115`, `register.php:91`.
- `403.php` dan `print_report.php` **tidak** memuat kontiva.css — 100% inline `<style>` + Tailwind CDN. Dua halaman ini harus ikut dimigrasi.
- Tailwind CDN (`cdn.tailwindcss.com`) dimuat di header, login, register, 403, print_report. Chart.js 4.4.0 (jsdelivr), Lucide UMD (unpkg), html5-qrcode (cameras). GSAP + ScrollTrigger + Lenis dari `/node_modules/…/dist`.
- Font: `@import` Google Fonts di kontiva.css (Plus Jakarta Sans + Inter) **dan** duplikat `@import` inline di login/register/403/print_report.
- JS: semua inline di halaman + `includes/footer.php` (clock, toast, sidebar toggle, Lenis/GSAP init). Tanpa bundler.

### (b) Partial
- Sudah partial: `includes/header.php` (head → sidebar → topbar → `<main>`), `includes/footer.php` (footer → bottom-nav → toast → script).
- Belum partial: `login.php`, `register.php` (duplikat penuh, 360 & 330 baris), `403.php`, `print_report.php` — masing-masing menulis `<html>`, font, style sendiri.

### (c) Halaman per role (dari `$navByRole`, `includes/header.php:31`; label dari `role_label()` di `includes/auth.php:91`)
| Role (kode) | Menu sidebar |
|---|---|
| `owner` (UI: Owner) | index, analytics, history, api/export_pdf, profile |
| `kasir` (UI: **Admin**) | index, history, profile |
| `developer` (UI: **Tim IT**) | group "Data pengunjung": index, analytics, history, export_pdf · group "Sistem": system, logs, cameras, users, settings |

Gerbang akses: `require_role(['owner','developer'])` analytics · `require_role('developer')` cameras, logs, system, users · `require_login()` index, history · `profile.php` panggil `require_login()` sendiri. `settings.php` dimuat tanpa `require_role` eksplisit (masuk menu developer) — **catat, jangan ubah**.

### (d) Library
Chart.js 4.4.0 · Lucide (SVG icon set) · Plus Jakarta Sans (heading) + Inter (body) · Tailwind CDN (utility) · GSAP/ScrollTrigger/Lenis · html5-qrcode (cameras).

### (e) Toggle sidebar saat ini
- HTML: `<button id="kSidebarToggle">` (`panel-left`) ada di **dalam `.k-topbar`**, sisi kiri, `aria-controls="kSidebar"`, `aria-expanded="true"` statis.
- CSS: `body.k-rail .k-sidebar{width:72px}` + `.k-content{margin-left:72px}` + `.k-topbar{left:72px}` (`kontiva.css:547-558`). Mobile <1024px: `.k-sidebar` off-canvas + `body.k-nav-open` + `.k-sidebar-backdrop`.
- JS: `includes/footer.php:93-135` — desktop toggle `k-rail`, mobile `k-nav-open`, Esc menutup, resize membersihkan state mode lain. State disimpan di `localStorage['kSidebarCollapsed']`, diterapkan inline sebelum paint di `header.php:117`.
- **Dark mode: BELUM ADA.** `settings.php` hanya punya opsi `logo_bg` (terang/gelap) — itu warna latar logo, bukan tema. Tidak ada `data-theme`, tidak ada `kontiva-theme`.

### (f) Token warna (dipertahankan untuk mode terang) — `kontiva.css:16`
`--k-primary #C2410C` · `--k-primary-hover #9A3412` · `--k-primary-soft #FFEDD5` · `--k-accent #F59F00` · `--k-bg #FFF8F0` · `--k-surface #FFFFFF` · `--k-border #F0E2D2` · `--k-text #1F1A17` · `--k-text-muted #6B5E55` · `--k-text-faint #A89080` · `--k-success #237A33` · `--k-warning #B45309` · `--k-danger #C92A2A` · `--k-info #1C7ED6` · `--k-crowd-{sepi #1554A8, normal #237A33, ramai #8A4B08, padat #B02525}` · sidebar owner `#2B1F18` / dev `#241A15` · radius 8/12/16/24 · 3 shadow.
Aksen sekunder dari logo (`assets/uploads/logo_1792546044.jpg`): merah `#CC1020`, hijau `#33A05C` → dipakai hemat untuk seri "keluar".

### Temuan di luar tugas (jangan diperbaiki di sini)
1. `settings.php` tanpa `require_role` eksplisit padahal berisi ubah pengaturan global (bandingkan page lain).
2. `register.php` menangkap `role` dari POST dan memvalidasi whitelist — pendaftaran mandiri bisa memilih `developer`/`owner` (escalation by design?). Catat, verifikasi dengan pemilik.
3. Tailwind CDN + `@import` font di 5 tempat berbeda = sumber drift gaya; CDN juga tidak bisa dipakai offline.
4. `assets/uploads/logo_1792546044.jpg` 150×150 (kecil untuk panel brand besar).

## Rencana (UI-1 … UI-4)

1. `tokens.css` baru: pindahkan token dari kontiva.css, tambah `[data-theme="dark"]`, `--r-sm:4px`/`--r-md:8px`, font display/body/mono, `color-scheme`.
2. `components.css`: page-header, stat-strip, panel hairline, tabel hairline, badge status, delta teks, empty-state, toast, tombol, input, radio-list. Shadow hanya modal/dropdown.
3. `includes/head.php` + inline anti-flash `data-theme` + tombol tema; `includes/sidebar.php`, `includes/topbar.php`, `includes/footer.php` dirapikan.
4. Toggle sidebar → kanan atas sidebar (terbuka: brand kiri + toggle kanan; rail: logo lalu toggle di bawahnya, center; mobile: hamburger topbar buka, toggle drawer tutup). `localStorage['kontiva-sidebar']`, `aria-expanded` dinamis.
5. Dark mode: `data-theme` di `<html>`, `kontiva-theme`, ikut `prefers-color-scheme`, chart baca CSS var + dengar `kontiva:themechange`, print selalu terang.
6. `includes/auth_layout.php` + `includes/art_counting_line.php`; login/register jadi slot form; radio-list peran vertikal.
7. Dashboard: hero "Pengunjung Hari Ini" + stat-strip 3 metrik satu panel; empty-state grafik; tabel hairline mono.
8. Halaman lain pakai komponen sama; migrasi 403 + print_report; hapus CSS mati; uji 375/768/1280.
