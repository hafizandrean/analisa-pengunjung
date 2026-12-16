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
---

## UI-1 — Token, komponen, layout shell, dark mode (SELESAI)

Dikerjakan di branch `raka` (branch `feat/ui-redesign` sudah di-merge lalu dihapus; konflik stash lama diselesaikan dengan mengambil sisi terbaru).

### Struktur CSS (3 file, urutan muat mengikat)
| File | Isi |
|---|---|
| `assets/css/tokens.css` | `@import` Google Fonts, `:root`, `[data-theme="dark"]`, jembatan utilitas Tailwind lama, `color-scheme`, font-display/body/mono, radius `--k-radius-sm:4px` / `--k-radius-lg:8px` |
| `assets/css/components.css` | page-header, hero, stat-strip, panel, tabel hairline, badge (status), delta teks, status dot, radio-list, menu avatar, tombol (primary/secondary/ghost), input, toast, empty-state, skeleton |
| `assets/css/kontiva.css` | reset & base, kerangka layout (sidebar/topbar/content/bottom-nav), rail, responsif, cetak, reduced-motion |

Semua halaman memuat urutan itu (`includes/header.php:106`, `login.php`, `register.php`, `403.php`). `print_report.php` tetap mandiri + selalu terang.

### Tipografi
Bricolage Grotesque (display: judul, angka besar, tombol) · Figtree (body) · JetBrains Mono (`[data-figure]`, `.k-mono`, Track ID, confidence, jam). Dimuat sekali di `tokens.css`; `@import` duplikat di login/register/403 dihapus. Angka pakai `tabular-nums`.

### Sidebar
- Tombol toggle di **kanan atas sidebar** (`#kSidebarToggle`), hamburger topbar (`#kNavToggle`) hanya untuk drawer <1024px. Tidak ada toggle di kanan topbar.
- Ikon chevron arah: kiri = tutup (terbuka), kanan = buka (rail).
- State di `localStorage['kontiva-sidebar']` = `rail|full`, kelas `.k-rail` di `<html>` agar tidak ada flash; `aria-expanded`/`aria-label` disinkronkan, Esc menutup drawer, transisi 0.25s, reduced-motion → `transition: none`.
- Rail: brand jadi kolom (logo di atas, toggle di bawah, rata tengah), label & nama user disembunyikan.

### Dark mode
`data-theme` di `<html>` dari `includes/theme_boot.php` (inline, di `<head>` sebelum CSS) → tersimpan `localStorage['kontiva-theme']` → selera OS → terang. Tombol topbar `#kThemeToggle` semua role (login/register dapat di UI-2). Event `kontiva:themechange` disiapkan untuk Chart.js. `settings.php` belum punya opsi tema, jadi belum ada mekanisme kembar.

### Topbar (semua role)
Status = titik + teks "Sistem aktif" (bukan pil) · tanggal + jam satu baris teks mono, bulan Indonesia ("05 Des 2026") · role tidak lagi jadi chip: masuk ke menu avatar (`<details>` native: nama, peran, Profil, Keluar).

### Verifikasi (server :8010)
- `sh tests/ui_smoke.sh` → semua ok (stylesheet berurutan, theme_boot ada, tanpa marker konflik, `php -l` seluruh file, 4 URL tanpa Fatal/Parse error, token gelap + blok cetak ada).
- Browser 1280 & 375: font Bricolage/Figtree/JetBrains termuat (`document.fonts.check`), rail 240→72→240 px dengan margin konten ikut, drawer mobile -240→0, `aria-label` ikut berubah, `scrollWidth == innerWidth` (tanpa overflow horizontal).
- Mode gelap: `body` `#14100E` di dashboard, login, dan 403 — tanpa kilatan saat reload.
- Catatan alat: transisi CSS dibekukan di tab headless, jadi pengukuran lebar dilakukan dengan transisi dimatikan.

### Berkas berubah
`assets/css/tokens.css` (baru) · `assets/css/components.css` (baru) · `assets/css/kontiva.css` · `includes/header.php` · `includes/footer.php` · `includes/theme_boot.php` · `login.php` · `register.php` · `403.php` · `print_report.php` · `tests/ui_smoke.sh` (baru) · `package.json`/`package-lock.json` + `docs/PROGRESS_UI.md` (dari commit unslop yang di-merge).

### Belum (fase berikut)
- UI-2: `auth_layout.php` + `art_counting_line.php`, login/register satu kerangka, radio-list peran, tombol tema di halaman auth.
- UI-3: dashboard hero sudah ada komponennya tapi halaman `index.php` belum memakainya; empty-state grafik; halaman role lain; 403/404 pakai garis hitung; chart ikut `kontiva:themechange`.
- UI-4: hapus `.k-role-badge`, `.k-section-icon`, jembatan Tailwind, `@import` sisa; uji AA tiap halaman; checklist S1–S9.
---

## UI-2 — Kerangka auth tunggal, garis hitung, radio-list peran (SELESAI)

### Satu kerangka untuk dua halaman
- `includes/auth_layout.php` memegang seluruh dokumen (head, `theme_boot`, 3 stylesheet, panel brand, tombol tema, footer privasi/©, script bersama).
- `login.php` dan `register.php` hanya mengisi slot: `$authTitle`, `$authHeadline`, `$authAlerts`, `$authBody`, `$authSwitch`, `$authScript`. Logika auth, CSRF, validasi, query, redirect **tidak disentuh** (baris 1–106 login, 1–82 register dipertahankan apa adanya).
- Baris 365 (login) + 336 (register) → **171 + 198** baris; markup duplikat hilang.

### Komposisi (spec §6)
- Desktop ≥900px: grid `5fr 7fr` (terukur 520/728 px di 1280). Kiri = form di atas background, tanpa kartu, rata kiri, maks 400px (terukur tepat 400). Logo asli + "Ayam Bang Jungko · KONTIVA" di kiri atas; catatan privasi + © di bawah.
- Kanan = panel warna brand (`--k-sidebar-owner-bg`), ornamen garis hitung bleed keluar tepi (kotak SVG -36px di atas viewport), satu headline display: *"Berapa orang yang lewat pintu hari ini?"* Tanpa paragraf, tanpa bullet.
- <900px: panel brand jadi banner 140px di atas form (terukur 140), headline 17px, tanpa overflow horizontal di 375 dan 768.
- Tombol tema (matahari/bulan) `position: fixed` pojok kanan atas, `aria-pressed` disinkronkan, `localStorage['kontiva-theme']` — mekanisme sama dengan topbar.
- Form: label di atas input, input radius 4px tanpa ikon di dalamnya, tombol tampil/sembunyikan password berupa **teks** di baris label, tombol utama datar warna sama di kedua halaman, keadaan memproses (tombol mati + teks "Memeriksa…"/"Mendaftar…"), error inline per field (register) dan alert atas (login).
- Radio-list peran vertikal (`name="role_selected"` di login, `name="role"` di register — nama field lama dipertahankan): tiap baris = nama peran + kalimat akses nyata dari RBAC; terpilih = bar aksen kiri 3px + latar tipis + cincin terisi di kanan (penanda non-warna).
- Tailwind CDN dihapus dari login & register (markup tidak lagi memakai utilitas); Lucide tetap untuk ikon tombol tema.

### Ornamen garis hitung
`includes/art_counting_line.php` — SVG inline: garis putus-putus mendatar (ambang pintu), titik berongga di atas, titik terisi di bawah, chevron arah masuk/keluar samar. Warna `currentColor` (jalan di dua tema), loop geser 40px/26s, `prefers-reduced-motion: reduce` → animasi mati. Siap dipakai ulang di empty state grafik dan 403/404 (UI-3).

### Verifikasi (server :8010)
- `sh tests/ui_smoke.sh` → exit 0 (chek baru: login & register memakai `auth_layout`, memakai `k-radio-list`, tanpa Tailwind CDN, `auth_layout` memakai garis hitung).
- Grid 5:7, inner form 400px, banner mobile 140px, `scrollWidth == innerWidth` di 375/768/1280, panel form scroll di viewport 577px (710 vs 577) sehingga CTA tetap terjangkau, muat penuh di 800px.
- Render terukur: 42 titik + 8 chevron, `animation: cl-drift 26s`, 0 ikon di dalam input, 3 radio berdeskripsi, tombol primary `#C2410C` + teks putih (5.18:1).
- POST register dengan data salah (token CSRF valid) → 3 error inline + 3 field merah, **tidak ada baris DB** (validasi gagal sebelum INSERT). POST dengan token salah → "Token keamanan tidak valid".
- `?pesan=keluar` → alert info tampil di atas form.
- Nama field yang dikirim sudah dicek di HTML hasil render: `role_selected`×3, `_csrf_token`, `identifier`, `password`; register: `role`×3, `email`, `password`, `password_confirm`.

### Checklist slop yang sudah tertutup di fase ini
- S1 (panel kiri headline+paragraf+4 bullet, kartu putih di tengah): hilang — panel kiri hanya brandmark + form, tanpa kartu.
- S3 (pil untuk non-status): tidak ada pil di halaman auth.
- S5 (ikon di dalam input, tombol berikon): input tanpa ikon; tombol utama tanpa ikon.
- S6 (copy generik "Masuk ke sistem", "real-time", "mengoptimalkan"): diganti kalimat konkret.
- S9 (login vs register beda logo/warna tombol/layout): satu kerangka, satu tombol, satu panel kanan.

### Berkas berubah
`includes/auth_layout.php` (baru) · `includes/art_counting_line.php` (baru) · `login.php` · `register.php` · `assets/css/components.css` (komponen auth, garis hitung, radio-list) · `tests/ui_smoke.sh`.

### Belum (UI-3)
`index.php` dan halaman role lain belum memakai komponen baru; grafik kosong masih sumbu 0–1.0; 403/404 belum memakai garis hitung; chart belum mendengar `kontiva:themechange`.

---

## UI-3 — Dashboard, halaman role lain, empty state, 403/404 (SELESAI)

Dikerjakan di branch `raka` (branch `feat/ui-redesign` sudah di-merge pada `849e573` lalu dihapus; tidak ada sisa konflik di working tree maupun remote).

### Dashboard (`index.php`, 480 baris diff)
- Angka hari ini jadi hero (`.k-hero`, angka display `data-figure`); di bawahnya satu baris teks `Masuk · Keluar · Di dalam` dengan pemisah titik, bukan pil (`index.php:92-111`).
- Total minggu ini, rata-rata harian, jam tersibuk → satu `.k-stat-strip` dalam satu panel, dipisah garis vertikal (`index.php:114-144`). Belum ada data = teks redup `—` / `Belum ada data`.
- Delta = teks berpanah `.k-delta--up/down/flat` (`index.php:102-128`), tanpa pil persentase.
- Grafik: legenda garis kecil (`.k-legend__mark`), grid hairline, tooltip dari token. Data kosong → `includes/empty_state.php` (garis hitung kecil) dan kanvas disembunyikan (`index.php:158-173`, `showEmpty()` di `index.php:284`), bukan sumbu 0–1.0.
- Tabel aktivitas: hairline, header sentence case, Track ID + confidence `k-mono`, arah masuk/keluar sebagai teks berwarna (`.k-dir`).
- Kuasa tema: `paint()` membaca `--k-chart-*` lalu `kontiva:themechange` memicu repaint tanpa reload (`index.php:252-263`).

### Halaman lain
`analytics.php` (3 shift dalam satu stat-strip + bar tipis `.k-bar`), `history.php` (filter di panel, pagination di kepala tabel), `system.php`, `logs.php`, `users.php`, `profile.php`, `settings.php`, `cameras.php` semuanya memakai `k-page-header`, `k-panel`, `k-table`, `k-btn`, `k-input`, `empty_state`.
- `settings.php`: empat kotak ikon tinted dibuang → kepala seksi hairline (`h2.k-panel__title` + deskripsi); pil zona waktu → `.k-status` teks; tombol simpan datar tanpa ikon/shadow; umpan balik pakai `.k-alert--success`.
- `cameras.php`: kotak ikon tinted di 4 tombol preset → ikon polos; laser pemindai gradient → garis solid 2px; label seksi `tracking-wider` → sentence case; badge live → `.k-status`.
- `403.php` memakai ornamen garis hitung + `.err` satu kolom.
- `404.php` baru + fallback di `router.php` (path tanpa berkas → 404 bergaya sama). Router tetap memblokir `includes/`, `config/`, dll (uji: `/includes/auth.php` → 403).

### Verifikasi (server :8010, router aktif)
- `php -l` seluruh file PHP bersih · `sh tests/ui_smoke.sh` 25/25 ok.
- 11 halaman × 2 tema × 2 lebar (375/1280 px): tidak ada `Fatal/Parse error`, tidak ada error JS, `scrollWidth == innerWidth` di semua halaman (tabel `users.php` menggulir di dalam panelnya sendiri).
- Mode gelap: tidak ada satu pun permukaan putih (`rgb(255,255,255)`) tersisa di `#kMain`; bayangan hanya pada modal (`users.php` 1, `cameras.php` 3); radius hasil ukur hanya `0px / 4px / 8px`.
- Toggle sidebar: 240 ↔ 72 px, konten & topbar ikut, tombol tetap di dalam sidebar (kanan atas: `top=19, gap=17`; rail: `top=56`, rata tengah), `aria-expanded`/`aria-label` ikut, state `kontiva-sidebar` bertahan setelah reload, drawer mobile `-240 → 0 → -240` lewat tombol di drawer. Tidak ada `#kSidebarToggle` di topbar.
- Auth: grid 737/400 px di 1280, banner penuh 359 px & form 319 px di 375, 3 radio peran, tombol tema ada, identik login vs register.
- Kontras (dihitung dari computed style): body 17.2 (terang) / 15.3 (gelap), teks redup 5.9 / 7.9, label kecil 5.2 / 5.6, teks sidebar 7.8 / 9.1 — semua ≥ 4.5:1.
- `@media print` memaksa token terang untuk semua halaman; `print_report.php` tetap dokumen mandiri bertema terang.

### Berkas berubah
`403.php` · `404.php` (baru) · `index.php` · `analytics.php` · `history.php` · `system.php` · `logs.php` · `users.php` · `profile.php` · `settings.php` · `cameras.php` · `config/lang.php` (copy) · `includes/empty_state.php` (baru) · `includes/art_counting_line.php` · `includes/footer.php` · `router.php` · `assets/css/components.css` · `assets/css/kontiva.css` · `tests/ui_smoke.sh`.

---

## UI-4 — Bersih-bersih, uji responsif, checklist S1–S9 (SELESAI)

### CSS mati yang dihapus
`.k-stat` + `.k-stat__label/__value/__sub` (digantikan `.k-stat-strip`), `.k-section-icon` (kotak ikon tinted), `.k-trend*` (digantikan `.k-delta`), `.k-role-badge*` (peran pindah ke menu avatar), aturan `#kMain .rounded-full:not(:empty)` (tidak ada lagi pil teks), gradient skeleton → blok datar berdenyut (`.k-pulse`, mati saat `prefers-reduced-motion`). Duplikat `tabular-nums` di media query dirapikan.
Sisa jembatan Tailwind di `components.css` (`.rounded*`, `.shadow*`, `.bg-slate-*`) **sengaja dipertahankan**: `settings.php` dan `cameras.php` masih memakai utilitas di markup besar. Ditandai komentar `ponytail:`; hapus setelah kedua halaman dipindah penuh ke `k-*` dan Tailwind CDN dilepas dari `includes/header.php`.

### Checklist S1–S9
| # | Status | Bukti |
|---|---|---|
| S1 | hilang | `includes/auth_layout.php` (satu dokumen, kiri brandmark + form tanpa kartu, kanan panel brand + satu headline); `login.php:1-171`, `register.php:1-198` |
| S2 | hilang | radius hanya `--k-radius-sm:4px` / `--k-radius-lg:8px` (`tokens.css`), hasil ukur `0/4/8px`; `box-shadow` hanya `.k-modal`/dropdown (`components.css:24,29,333`) |
| S3 | hilang | delta = `.k-delta` teks panah (`index.php:102-128`); pil zona waktu → `.k-status` (`settings.php`); peran → menu avatar (`includes/header.php:248-264`) |
| S4 | hilang | hero + stat-strip satu panel (`index.php:92-144`) |
| S5 | hilang | kotak ikon tinted dihapus (`settings.php`, `cameras.php`); input auth tanpa ikon; tombol utama teks saja |
| S6 | hilang | copy konkret di `config/lang.php` + headline auth "Berapa orang yang lewat pintu hari ini?"; grep `real-time\|mengoptimalkan\|Masuk ke sistem` = 0 |
| S7 | hilang | `includes/empty_state.php` + `showEmpty()` (`index.php:158-173,284`); sumbu kosong tidak dirender |
| S8 | hilang | gradient markup = 0, skeleton tanpa gradient, emoji = 0 (grep), `text-transform:uppercase`/`tracking-*` = 0 |
| S9 | hilang | satu `auth_layout.php`, tombol `k-btn k-btn--primary k-btn--block` di kedua halaman (`login.php:164`, `register.php:171`), panel kanan sama |

### Uji akhir
- `sh tests/ui_smoke.sh` → 25/25 ok + `php -l` semua file.
- 375/768/1280 px, terang & gelap: tanpa overflow horizontal, tanpa error JS.
- Berkas uji sementara `_preview_page.php` (injeksi sesi untuk screenshot) dihapus sebelum commit.

### Temuan (tidak diperbaiki, di luar tugas UI)
1. `settings.php` tanpa `require_role` eksplisit (sudah dicatat di UI-0).
2. `register.php` masih menerima pilihan peran `owner`/`developer` dari POST.
3. Tailwind CDN masih dimuat di `includes/header.php` hanya untuk sisa markup dua halaman.
4. `settings.php` mengubah `logo_shape` sebagai kelas Tailwind (`rounded-xl`/`rounded-full`) sehingga nilai itu ikut membentuk radius di sidebar; kalau Tailwind dilepas, pemetaan ini perlu diganti token.
