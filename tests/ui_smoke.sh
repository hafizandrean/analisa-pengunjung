#!/bin/sh
# Uji asap UI-1: style termuat berurutan, anti-flash tema ada, tidak ada fatal PHP.
# Pakai: sh tests/ui_smoke.sh [url-dasar]     (default http://localhost:8010)
set -e
BASE="${1:-http://localhost:8010}"
cd "$(dirname "$0")/.."
fail=0
chk() { if [ $1 -eq 0 ]; then printf 'ok   %s\n' "$2"; else printf 'FAIL %s\n' "$2"; fail=1; fi; }

# 1) tiga stylesheet ada
for f in assets/css/tokens.css assets/css/components.css assets/css/kontiva.css; do
  [ -s "$f" ]; chk $? "$f ada"
done

# 2) setiap dokumen HTML memuat tokens → components → kontiva, dan theme_boot sebelum </head>
for f in includes/header.php includes/auth_layout.php 403.php; do
  ord=$(grep -o 'assets/css/\(tokens\|components\|kontiva\)\.css' "$f" | tr '\n' ' ')
  [ "$ord" = "assets/css/tokens.css assets/css/components.css assets/css/kontiva.css " ]; chk $? "$f urutan stylesheet"
  grep -q "theme_boot.php" "$f"; chk $? "$f memuat theme_boot"
done

# 2b) login & register memakai SATU kerangka, tanpa framework CSS tambahan
for f in login.php register.php; do
  grep -q "includes/auth_layout.php" "$f"; chk $? "$f memakai auth_layout"
  grep -q 'k-radio-list' "$f"; chk $? "$f memakai radio-list peran"
  ! grep -q 'cdn.tailwindcss.com' "$f"; chk $? "$f tanpa Tailwind CDN"
done
grep -q 'art_counting_line.php' includes/auth_layout.php; chk $? "auth_layout memakai garis hitung"

# 3) tidak ada sisa konflik / font lama
! grep -rq '^<<<<<<<\|^>>>>>>>' --include=*.php --include=*.css . ; chk $? "tanpa marker konflik"
! grep -Eq "font-family: *'(Plus Jakarta Sans|Inter)'" assets/css/kontiva.css assets/css/components.css ; chk $? "komponen tidak set font lama sebagai utama"

# 4) semua PHP lolos php -l
phpfail=0
for f in $(git ls-files '*.php'); do php -l "$f" >/dev/null 2>&1 || { phpfail=1; echo "  gagal: $f"; }; done
chk $phpfail "php -l semua file"

# 5) server menjawab tanpa Fatal/Parse error
for u in /login.php /register.php /403.php /assets/css/tokens.css; do
  body=$(curl -s "$BASE$u")
  case "$body" in *"Fatal error"*|*"Parse error"*) r=1;; *) r=0;; esac
  chk $r "GET $u bersih"
done

# 6) mode gelap punya token (data-theme] + print memaksa terang
grep -q 'data-theme="dark"' assets/css/tokens.css; chk $? "token mode gelap"
grep -q '@media print' assets/css/kontiva.css; chk $? "blok cetak"

# 7) keadaan kosong & halaman galat
[ -s includes/empty_state.php ]; chk $? "partial empty_state ada"
[ -s 404.php ]; chk $? "halaman 404 ada"
grep -q '404.php' router.php; chk $? "router memakai 404.php"
grep -q 'empty_state.php' index.php; chk $? "dashboard memakai empty_state"

# 8) tanpa gradient, dan hanya dua nilai radius di token
! grep -q 'linear-gradient\|radial-gradient' assets/css/components.css assets/css/kontiva.css; chk $? "komponen tanpa gradient"
grep -q -- '--k-radius-sm: *4px' assets/css/tokens.css && grep -q -- '--k-radius-lg: *8px' assets/css/tokens.css; chk $? "dua nilai radius"

# 9) pendaftaran mandiri: tertutup kecuali REGISTER_OPEN=1
if grep -q '^REGISTER_OPEN=1' .env 2>/dev/null; then
  printf 'skip %s\n' "REGISTER_OPEN=1 — pendaftaran dibuka"
else
  code=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/register.php")
  [ "$code" = "302" ]; chk $? "register.php menolak pendaftaran (302)"
fi

# 10) kelola akun punya aksi buat akun
grep -q "create_user" api/dev_users.php; chk $? "api/dev_users.php: create_user"
grep -q "createUserModal" users.php; chk $? "users.php: modal tambah akun"
grep -q "X-CSRF-Token" includes/auth.php; chk $? "token CSRF rotasi dikirim ke klien"

exit $fail
