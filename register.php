<?php
/**
 * register.php — Pendaftaran akun KONTIVA
 * Cukup email + password. Data lain dilengkapi user di menu Profil.
 * Role default: kasir (label "Admin"); Tim IT dapat mengubahnya di Kelola Akun.
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

kontiva_session_start();
if (!empty($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$errors  = [];
$success = false;
$email   = '';
$role    = 'kasir';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();

    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';
    $role     = $_POST['role'] ?? 'kasir';

    if (!in_array($role, ['owner', 'kasir', 'developer'], true)) {
        $errors['role'] = 'Peran tidak valid.';
    }

    if ($email === '') {
        $errors['email'] = 'Email wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Format email tidak valid.';
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Password minimal 8 karakter.';
    } elseif (!preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Password harus mengandung huruf dan angka.';
    }

    if ($password !== $confirm) {
        $errors['password_confirm'] = 'Konfirmasi password tidak cocok.';
    }

    if (empty($errors)) {
        try {
            $pdo = getDBConnection();

            $cek = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $cek->execute([$email]);

            if ((int)$cek->fetchColumn() > 0) {
                $errors['email'] = 'Email sudah terdaftar.';
            } else {
                $pdo->prepare('INSERT INTO users (id, email, password_hash, role) VALUES (?, ?, ?, ?)')
                    ->execute(['usr-' . bin2hex(random_bytes(6)), $email,
                               password_hash($password, PASSWORD_BCRYPT), $role]);

                try {
                    $pdo->prepare("INSERT INTO log_sistem (level, sumber, pesan) VALUES ('INFO', 'auth', ?)")
                        ->execute(["Akun baru terdaftar: {$email} ({$role})"]);
                } catch (Exception $e) {}

                $success = true;
                $email   = '';
            }
        } catch (Exception $e) {
            $errors['_global'] = 'Gagal mendaftarkan akun. Coba lagi.';
        }
    }
}

try {
    $restaurantName = getSetting('restaurant_name', 'Ayam Bang Jungko');
} catch (Exception $e) {
    $restaurantName = 'Ayam Bang Jungko';
}
?><!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar — KONTIVA | <?= e($restaurantName) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="/assets/css/kontiva.css">
    <?php include __DIR__ . '/includes/theme_boot.php'; ?>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600&display=swap');
        *, body { font-family: 'Inter', system-ui, sans-serif; }
        h1, h2, h3, .font-heading { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
        /* Token kontiva.css — tema gelap berlaku di sini juga */
        :root {
            --primary: var(--k-primary); --primary-hover: var(--k-primary-hover);
            --primary-soft: var(--k-primary-soft); --accent: var(--k-accent);
            --bg: var(--k-bg); --surface: var(--k-surface);
            --border: var(--k-border); --text: var(--k-text); --text-muted: var(--k-text-muted);
            --sidebar-bg: var(--k-sidebar-owner-bg); --faint: var(--k-text-muted);
            --field-border: color-mix(in srgb, var(--k-text) 18%, var(--k-border));
        }
        .fld {
            width: 100%; padding: 10px 14px; border-radius: 8px;
            border: 1px solid var(--field-border); background: var(--surface);
            color: var(--text); font-size: 14px;
            transition: border-color .15s, box-shadow .15s;
        }
        .fld::placeholder { color: var(--faint); }
        .fld:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px color-mix(in srgb, var(--k-primary) 18%, transparent); }
        .fld--err { border-color: var(--k-danger); }
        .role-card {
            display: flex; align-items: center; gap: 8px;
            padding: 10px 12px; border-radius: 8px;
            border: 1px solid var(--field-border); background: var(--surface);
            cursor: pointer; user-select: none;
            transition: border-color .15s, background-color .15s;
        }
        .role-card:hover { border-color: var(--k-text-faint); }
        .role-card:has(input:checked) { border-color: var(--primary); background: var(--primary-soft); }
        .role-card:has(input:focus-visible) { box-shadow: 0 0 0 3px color-mix(in srgb, var(--k-primary) 20%, transparent); }
        .role-card__icon { color: var(--text-muted); display: flex; }
        .role-card__label { font-size: 13px; font-weight: 600; color: var(--text); }
        .role-card:has(input:checked) .role-card__icon,
        .role-card:has(input:checked) .role-card__label { color: var(--k-primary-ink); }
        .strength-bar { height:4px; border-radius:2px; transition: width .3s, background .3s; }
        @media(prefers-reduced-motion:reduce){*{transition-duration:.01ms !important;}}
    </style>
</head>
<body class="min-h-screen flex" style="background:var(--bg)">

    <!-- Panel kiri (desktop) -->
    <div class="hidden lg:flex flex-col justify-between w-[420px] shrink-0 p-10"
         style="background:var(--sidebar-bg)">

        <div>
            <div class="flex items-center gap-3 mb-12">
                <?php if (!empty($restaurantLogo) && file_exists(__DIR__ . '/' . $restaurantLogo)): ?>
                <div class="w-11 h-11 rounded-xl bg-white/10 overflow-hidden shrink-0 flex items-center justify-center">
                    <img src="<?= e($restaurantLogo) ?>" alt="" class="w-full h-full object-contain p-1">
                </div>
                <?php else: ?>
                <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 bg-white/10">
                    <i data-lucide="scan-line" class="w-5 h-5" style="color:var(--accent)"></i>
                </div>
                <?php endif; ?>
                <div>
                    <div class="font-heading font-semibold text-white text-sm"><?= e($restaurantName) ?></div>
                    <div class="text-xs" style="color:#F59F00">KONTIVA Analytics</div>
                </div>
            </div>
            <h2 class="font-heading font-semibold text-[2rem] leading-[1.15] text-white mb-4" style="text-wrap:balance">
                Bergabung<br>dengan <span style="color:var(--accent)">KONTIVA</span>
            </h2>
            <p class="text-sm leading-relaxed" style="color:#a89080">
                Cukup email dan password. Nama lengkap dan data lainnya dilengkapi kapan saja di menu Profil.
            </p>
            <div class="mt-8 p-4 rounded-xl border" style="background:rgba(255,255,255,.05);border-color:rgba(255,255,255,.1)">
                <div class="flex items-center gap-2 text-sm font-semibold mb-2" style="color:var(--accent)">
                    <i data-lucide="shield-check" class="w-4 h-4"></i> Akun Baru
                </div>
                <p class="text-xs leading-relaxed" style="color:#a89080">
                    Pilih peran akun saat mendaftar. Pemilik atau Tim IT dapat menyesuaikan hak aksesnya kapan saja.
                </p>
            </div>
        </div>
        <div class="text-xs" style="color:#A89080">© <?= date('Y') ?> <?= e($restaurantName) ?></div>
    </div>

    <!-- Kanan: form -->
    <div class="flex-1 flex items-center justify-center p-6 lg:p-10 overflow-y-auto">
        <div class="w-full max-w-md py-4">

            <div class="lg:hidden text-center mb-8">
                <?php if (!empty($restaurantLogo) && file_exists(__DIR__ . '/' . $restaurantLogo)): ?>
                <div class="inline-flex w-14 h-14 rounded-xl mb-3 overflow-hidden bg-white">
                    <img src="<?= e($restaurantLogo) ?>" alt="" class="w-full h-full object-contain p-1.5">
                </div>
                <?php else: ?>
                <div class="inline-flex items-center justify-center w-14 h-14 rounded-xl mb-3" style="background:var(--primary)">
                    <i data-lucide="scan-line" class="w-7 h-7 text-white"></i>
                </div>
                <?php endif; ?>
                <h1 class="font-heading font-semibold text-2xl" style="color:var(--text)"><?= e($restaurantName) ?></h1>
            </div>

            <?php if ($success): ?>
            <div class="rounded-2xl p-8 text-center border" style="background:var(--surface);border-color:var(--border);box-shadow:0 1px 2px rgba(31,26,23,.04),0 12px 32px -16px rgba(31,26,23,.18)">
                <div class="inline-flex items-center justify-center w-16 h-16 rounded-xl mb-4" style="background:#DCFCE7">
                    <i data-lucide="check" class="w-8 h-8" style="color:#2F9E44"></i>
                </div>
                <h2 class="font-heading font-semibold text-lg mb-2" style="color:var(--text)">Akun berhasil dibuat</h2>
                <p class="text-sm mb-6" style="color:var(--text-muted)">
                    Silakan login dengan email dan password yang baru Anda buat.
                </p>
                <a href="login.php" class="k-btn k-btn--primary">
                    <i data-lucide="log-in" class="w-4 h-4"></i>
                    Ke Halaman Login
                </a>
            </div>

            <?php else: ?>
            <?php if (!empty($errors['_global'])): ?>
            <div class="flex items-center gap-3 p-3.5 rounded-2xl mb-4 text-sm bg-red-50 border border-red-200 text-red-700">
                <i data-lucide="x-circle" class="w-4 h-4 shrink-0"></i>
                <span><?= e($errors['_global']) ?></span>
            </div>
            <?php endif; ?>

            <div class="rounded-2xl p-6 border" style="background:var(--surface);border-color:var(--border);box-shadow:0 1px 2px rgba(31,26,23,.04),0 12px 32px -16px rgba(31,26,23,.18)">
                <h2 class="font-heading font-semibold text-lg mb-1" style="color:var(--text);text-wrap:balance">Daftar akun</h2>
                <p class="text-sm mb-6" style="color:var(--text-muted)">Pilih peran, lalu isi email dan password.</p>

                <form method="POST" class="space-y-4" novalidate>
                    <?= csrf_field() ?>

                    <div>
                        <span class="block text-xs font-semibold mb-2" style="color:var(--text)">Daftar sebagai</span>
                        <div class="grid grid-cols-3 gap-2">
                            <?php foreach ([
                                ['owner',     'Owner',  'store'],
                                ['kasir',     'Admin',  'receipt'],
                                ['developer', 'Tim IT', 'monitor'],
                            ] as [$val, $lbl, $icon]): ?>
                            <label class="role-card">
                                <input type="radio" name="role" value="<?= $val ?>" class="sr-only"
                                       <?= $role === $val ? 'checked' : '' ?>>
                                <span class="role-card__icon"><i data-lucide="<?= $icon ?>" class="w-4 h-4"></i></span>
                                <span class="role-card__label"><?= $lbl ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <?php if (!empty($errors['role'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['role']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="email" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">Email</label>
                        <input type="email" id="email" name="email" autocomplete="email" required
                               value="<?= e($email) ?>"
                               class="fld <?= !empty($errors['email']) ? 'fld--err' : '' ?>"
                               placeholder="email@domain.com">
                        <?php if (!empty($errors['email'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['email']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="reg_password" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">Password</label>
                        <div class="relative">
                            <input type="password" id="reg_password" name="password" autocomplete="new-password" required
                                   class="fld <?= !empty($errors['password']) ? 'fld--err' : '' ?>" style="padding-right:44px"
                                   placeholder="Min. 8 karakter, huruf + angka"
                                   oninput="updateStrength(this.value)">
                            <button type="button" onclick="toggleRegPass()" aria-label="Tampilkan password"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5" style="color:var(--text-muted)">
                                <i data-lucide="eye" class="w-4 h-4" id="regEyeIcon"></i>
                            </button>
                        </div>
                        <div class="mt-2 h-1 rounded-full overflow-hidden" style="background:#F0E2D2">
                            <div id="strengthBar" class="strength-bar" style="width:0%;background:#E8590C"></div>
                        </div>
                        <p id="strengthText" class="text-[10px] mt-1" style="color:var(--text-muted)">Masukkan password</p>
                        <?php if (!empty($errors['password'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['password']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label for="password_confirm" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">Ulangi Password</label>
                        <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required
                               class="fld <?= !empty($errors['password_confirm']) ? 'fld--err' : '' ?>"
                               placeholder="Ulangi password">
                        <?php if (!empty($errors['password_confirm'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['password_confirm']) ?></p>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="k-btn k-btn--primary w-full" style="padding:11px 16px">
                        <i data-lucide="user-plus" class="w-4 h-4"></i>
                        Daftar Sekarang
                    </button>

                    <p class="text-center text-sm pt-1" style="color:var(--text-muted)">
                        Sudah punya akun?
                        <a href="login.php" class="font-semibold underline-offset-2 hover:underline" style="color:var(--primary)">Masuk</a>
                    </p>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>

<script>
lucide.createIcons();

function toggleRegPass() {
    const inp = document.getElementById('reg_password');
    const icon = document.getElementById('regEyeIcon');
    inp.type = inp.type === 'password' ? 'text' : 'password';
    icon.setAttribute('data-lucide', inp.type === 'password' ? 'eye' : 'eye-off');
    lucide.createIcons();
}

function updateStrength(val) {
    const bar = document.getElementById('strengthBar');
    const txt = document.getElementById('strengthText');
    if (!bar || !txt) return;
    let score = 0;
    if (val.length >= 8) score++;
    if (/[a-z]/.test(val) && /[A-Z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^a-zA-Z0-9]/.test(val)) score++;

    const levels = [
        { w: '0%',   bg: '#F0E2D2', text: 'Masukkan password' },
        { w: '25%',  bg: '#E03131', text: 'Lemah' },
        { w: '50%',  bg: '#F59F00', text: 'Sedang' },
        { w: '75%',  bg: '#2F9E44', text: 'Kuat' },
        { w: '100%', bg: '#2F9E44', text: 'Sangat kuat' },
    ];
    const lvl = val.length === 0 ? levels[0] : levels[Math.min(score, 4)];
    bar.style.width = lvl.w;
    bar.style.background = lvl.bg;
    txt.textContent = lvl.text;
    txt.style.color = lvl.bg;
}
</script>
</body>
</html>
