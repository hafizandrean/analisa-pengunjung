<?php
/**
 * login.php — Halaman Login KONTIVA
 * Fitur: pemilihan role (Owner/Developer), rate limiting, session hardening
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

// Sudah login? Redirect sesuai role
kontiva_session_start();
if (!empty($_SESSION['user'])) {
    $role = $_SESSION['user']['role'] ?? 'kasir';
    header('Location: ' . ($role === 'developer' ? 'system.php' : 'index.php'));
    exit;
}

$error = '';
$selectedRole = $_POST['role_selected'] ?? 'owner';
$filledIdentifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier   = trim($_POST['identifier'] ?? '');
    $password     = $_POST['password'] ?? '';
    $selectedRole = $_POST['role_selected'] ?? 'owner';
    $filledIdentifier = htmlspecialchars($identifier, ENT_QUOTES, 'UTF-8');

    if (!in_array($selectedRole, ['owner', 'kasir', 'developer'], true)) {
        $error = 'Role tidak valid.';
    } elseif (empty($identifier) || empty($password)) {
        $error = 'Email/username dan password wajib diisi.';
    } else {
        $ip = get_client_ip();
        // Rate limit check
        if (check_rate_limit($identifier, $ip)) {
            $error = 'Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.';
        } else {
            try {
                $pdo = getDBConnection();
                // Cari berdasarkan email ATAU username
                $stmt = $pdo->prepare(
                    "SELECT * FROM users WHERE (email = ? OR username = ?) AND is_active = 1 LIMIT 1"
                );
                $stmt->execute([$identifier, $identifier]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password_hash'])) {
                    // Validasi role yang dipilih = role akun
                    if ($user['role'] !== $selectedRole) {
                        record_login_attempt($identifier, $ip, false);
                        $error = 'Kredensial tidak valid atau role tidak sesuai.';
                    } else {
                        // Login sukses
                        record_login_attempt($identifier, $ip, true);
                        session_regenerate_id(true);
                        $_SESSION['user'] = [
                            'id'        => $user['id'],
                            'email'     => $user['email'],
                            'username'  => $user['username'] ?? '',
                            'full_name' => $user['full_name'] ?? ($user['nama_lengkap'] ?? ''),
                            'role'      => $user['role'],
                        ];
                        $_SESSION['_last_activity'] = time();
                        // Update last_login
                        try {
                            $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
                        } catch(Exception $e) {}

                        // Redirect sesuai role
                        $redirect = $_GET['redirect'] ?? ($selectedRole === 'developer' ? 'system.php' : 'index.php');
                        // Sanitasi redirect
                        if (!preg_match('/^[a-zA-Z0-9_\-\.\/]+\.php$/', $redirect)) {
                            $redirect = ($selectedRole === 'developer') ? 'system.php' : 'index.php';
                        }
                        header('Location: ' . $redirect);
                        exit;
                    }
                } else {
                    record_login_attempt($identifier, $ip, false);
                    $error = 'Kredensial tidak valid atau role tidak sesuai.';
                }
            } catch (Exception $e) {
                error_log('[KONTIVA] Login error: ' . $e->getMessage());
                $error = 'Terjadi kesalahan sistem. Silakan coba lagi.';
            }
        }
    }
}

// Pesan dari sistem (mis. logout, sesi habis)
$pesan = $_GET['pesan'] ?? '';
$pesanMap = [
    'keluar'       => ['type' => 'info', 'text' => 'Anda telah berhasil keluar dari sistem.'],
    'sesi_habis'   => ['type' => 'warn', 'text' => 'Sesi Anda telah berakhir. Silakan login kembali.'],
    'akses_ditolak'=> ['type' => 'warn', 'text' => 'Akses ditolak. Silakan login terlebih dahulu.'],
];
$notif = $pesanMap[$pesan] ?? null;

// Logo & nama dari settings
try {
    $restaurantName = getSetting('restaurant_name', 'Ayam Bang Jungko');
    $restaurantLogo = getSetting('restaurant_logo', '');
} catch (Exception $e) {
    $restaurantName = 'Ayam Bang Jungko';
    $restaurantLogo = '';
}
?><!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — KONTIVA | <?= e($restaurantName) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800&family=Inter:wght@400;500;600&display=swap');
        *, body { font-family: 'Inter', system-ui, sans-serif; }
        h1, h2, h3, .font-heading { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }

        :root {
            --primary: #C2410C;
            --primary-hover: #9A3412;
            --primary-soft: #FFEDD5;
            --accent: #F59F00;
            --sidebar-bg: #2B1F18;
            --faint: #8A7566;
            --bg: #FFF8F0;
            --surface: #FFFFFF;
            --border: #F0E2D2;
            --text: #1F1A17;
            --text-muted: #6B5E55;
        }

        /* Field: satu gaya untuk semua input, focus state nyata */
        .fld {
            width: 100%; padding: 10px 14px; border-radius: 8px;
            border: 1px solid var(--border); background: var(--surface);
            color: var(--text); font-size: 14px;
            transition: border-color .15s, box-shadow .15s;
        }
        .fld::placeholder { color: var(--faint); }
        .fld:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(194,65,12,.14); }
        .fld--icon { padding-left: 38px; }

        /* Pemilih peran: satu sinyal untuk state terpilih; border tetap 1px supaya tidak bergeser */
        .role-card {
            display: flex; align-items: center; gap: 8px;
            padding: 10px 12px; border-radius: 8px;
            border: 1px solid var(--border); background: var(--surface);
            cursor: pointer; user-select: none;
            transition: border-color .15s, background-color .15s;
        }
        .role-card:hover { border-color: #D9C4AE; }
        .role-card:has(input:checked) { border-color: var(--primary); background: var(--primary-soft); }
        .role-card:has(input:focus-visible) { box-shadow: 0 0 0 3px rgba(194,65,12,.16); }
        .role-card__icon { color: var(--text-muted); display: flex; }
        .role-card__label { font-size: 13px; font-weight: 600; color: var(--text); }
        .role-card:has(input:checked) .role-card__icon,
        .role-card:has(input:checked) .role-card__label { color: var(--primary); }

        /* Password strength bar */
        .strength-bar { height: 4px; border-radius: 2px; transition: width .3s, background .3s; }

        /* Toast */
        .toast { animation: slideIn .3s ease; }
        @keyframes slideIn { from { opacity:0; transform:translateY(-8px); } to { opacity:1; transform:translateY(0); } }
    </style>
</head>
<body class="min-h-screen flex" style="background:var(--bg)">

    <!-- Desktop: Kolom Kiri — Brand Panel -->
    <div class="hidden lg:flex flex-col justify-between w-[420px] shrink-0 p-10"
         style="background:var(--sidebar-bg)">

        <!-- Logo + Nama -->
        <div>
            <div class="flex items-center gap-3 mb-12">
                <?php if (!empty($restaurantLogo) && file_exists(__DIR__ . '/' . $restaurantLogo)): ?>
                    <div class="w-11 h-11 rounded-xl bg-white/10 overflow-hidden flex items-center justify-center shrink-0">
                        <img src="<?= e($restaurantLogo) ?>" alt="" class="w-full h-full object-contain p-1">
                    </div>
                <?php else: ?>
                    <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 bg-white/10">
                        <i data-lucide="utensils-crossed" class="w-5 h-5" style="color:var(--accent)"></i>
                    </div>
                <?php endif; ?>
                <div>
                    <div class="font-heading font-bold text-white text-sm"><?= e($restaurantName) ?></div>
                    <div class="text-xs" style="color:#F59F00">KONTIVA Analytics</div>
                </div>
            </div>

            <div class="space-y-6">
                <h2 class="font-heading font-extrabold text-[2rem] leading-[1.15]" style="color:#fff;text-wrap:balance">
                    Pantau pengunjung<br>
                    <span style="color:var(--accent)">secara real-time</span>
                </h2>
                <p class="text-sm leading-relaxed" style="color:#a89080">
                    Sistem penghitung pengunjung berbasis CCTV & AI untuk membantu Anda memahami pola kunjungan dan mengoptimalkan operasional restoran.
                </p>
            </div>

            <!-- Feature list -->
            <div class="mt-10 space-y-3">
                <?php foreach ([
                    ['bar-chart-3', 'Dashboard ringkasan pengunjung real-time'],
                    ['shield-check', 'Data privasi — tidak menyimpan foto wajah'],
                    ['file-text', 'Ekspor laporan PDF otomatis'],
                    ['activity', 'Monitoring kesehatan sistem CCTV'],
                ] as [$icon, $text]): ?>
                <div class="flex items-center gap-3 text-sm" style="color:#C0A090">
                    <i data-lucide="<?= $icon ?>" class="w-4 h-4 shrink-0" style="color:var(--accent)"></i>
                    <?= $text ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Footer brand -->
        <div class="text-xs" style="color:#A89080">
            © <?= date('Y') ?> <?= e($restaurantName) ?> &middot; UU PDP No. 27/2022
        </div>
    </div>

    <!-- Kolom Kanan — Form Login -->
    <div class="flex-1 flex items-center justify-center p-6 lg:p-12">
        <div class="w-full max-w-md">

            <!-- Mobile: Brand -->
            <div class="lg:hidden text-center mb-8">
                <?php if (!empty($restaurantLogo) && file_exists(__DIR__ . '/' . $restaurantLogo)): ?>
                <div class="inline-flex w-14 h-14 rounded-xl mb-3 overflow-hidden bg-white">
                    <img src="<?= e($restaurantLogo) ?>" alt="" class="w-full h-full object-contain p-1.5">
                </div>
                <?php else: ?>
                <div class="inline-flex items-center justify-center w-14 h-14 rounded-xl mb-3" style="background:var(--primary)">
                    <i data-lucide="utensils-crossed" class="w-7 h-7 text-white"></i>
                </div>
                <?php endif; ?>
                <h1 class="font-heading font-black text-2xl" style="color:var(--text)"><?= e($restaurantName) ?></h1>
                <p class="text-sm mt-1" style="color:var(--text-muted)">KONTIVA — Sistem Analitik Pengunjung</p>
            </div>

            <!-- Notif sistem -->
            <?php if ($notif): ?>
            <div class="toast flex items-center gap-3 p-3.5 rounded-2xl mb-5 text-sm border
                <?= $notif['type'] === 'warn' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-blue-50 border-blue-200 text-blue-800' ?>">
                <i data-lucide="<?= $notif['type'] === 'warn' ? 'alert-triangle' : 'info' ?>" class="w-4 h-4 shrink-0"></i>
                <span><?= e($notif['text']) ?></span>
            </div>
            <?php endif; ?>

            <!-- Error -->
            <?php if ($error): ?>
            <div class="toast flex items-center gap-3 p-3.5 rounded-2xl mb-5 text-sm border bg-red-50 border-red-200 text-red-700">
                <i data-lucide="x-circle" class="w-4 h-4 shrink-0"></i>
                <span><?= e($error) ?></span>
            </div>
            <?php endif; ?>

            <!-- Form Card -->
            <div class="rounded-2xl p-6 border" style="background:var(--surface);border-color:var(--border);box-shadow:0 1px 2px rgba(31,26,23,.04),0 12px 32px -16px rgba(31,26,23,.18)">
                <h2 class="font-heading font-bold text-lg mb-1" style="color:var(--text);text-wrap:balance">Masuk ke sistem</h2>
                <p class="text-sm mb-6" style="color:var(--text-muted)">Pilih peran akun, lalu masukkan kredensial.</p>

                <form method="POST" id="loginForm" class="space-y-4" novalidate>
                    <?= csrf_field() ?>

                    <!-- Pemilihan Role -->
                    <div>
                        <span class="block text-xs font-semibold mb-2" style="color:var(--text)">Masuk sebagai</span>
                        <div class="grid grid-cols-3 gap-2">
                            <?php foreach ([
                                ['owner',     'Owner',  'store'],
                                ['kasir',     'Admin',  'receipt'],
                                ['developer', 'Tim IT', 'monitor'],
                            ] as [$val, $lbl, $icon]): ?>
                            <label class="role-card">
                                <input type="radio" name="role_selected" value="<?= $val ?>" class="sr-only"
                                       <?= $selectedRole === $val ? 'checked' : '' ?>>
                                <span class="role-card__icon"><i data-lucide="<?= $icon ?>" class="w-4 h-4"></i></span>
                                <span class="role-card__label"><?= $lbl ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Email / Username -->
                    <div>
                        <label for="identifier" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">
                            Email atau Username
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5" style="color:var(--text-muted)">
                                <i data-lucide="user" class="w-4 h-4"></i>
                            </span>
                            <input type="text" id="identifier" name="identifier"
                                   value="<?= $filledIdentifier ?>"
                                   autocomplete="username"
                                   placeholder="email@domain.com atau username"
                                   class="fld fld--icon" required>
                        </div>
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">
                            Password
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5" style="color:var(--text-muted)">
                                <i data-lucide="lock" class="w-4 h-4"></i>
                            </span>
                            <input type="password" id="password" name="password"
                                   autocomplete="current-password"
                                   placeholder="••••••••"
                                   class="fld fld--icon" style="padding-right:44px" required>
                            <button type="button" onclick="togglePassword()"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5 transition-colors"
                                    style="color:var(--text-muted)"
                                    aria-label="Tampilkan/sembunyikan password">
                                <i data-lucide="eye" class="w-4 h-4" id="eyeIcon"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Tombol Masuk -->
                    <button type="submit" id="btnSubmit" class="k-btn k-btn--primary w-full" style="padding:11px 16px">
                        <i data-lucide="log-in" class="w-4 h-4"></i>
                        <span>Masuk</span>
                    </button>

                    <!-- Link Register -->
                    <p class="text-center text-sm pt-1" style="color:var(--text-muted)">
                        Belum punya akun?
                        <a href="register.php" class="font-semibold underline-offset-2 hover:underline" style="color:var(--primary)">Daftar</a>
                    </p>
                </form>
            </div>

            <!-- Footer -->
            <p class="text-center text-xs mt-6" style="color:var(--text-muted)">
                Data bersifat agregat — tidak menyimpan citra pengunjung (UU PDP No. 27/2022)
            </p>
        </div>
    </div>

<script>
lucide.createIcons();

// Toggle password visibility
function togglePassword() {
    const inp = document.getElementById('password');
    const icon = document.getElementById('eyeIcon');
    if (inp.type === 'password') {
        inp.type = 'text';
        icon.setAttribute('data-lucide', 'eye-off');
    } else {
        inp.type = 'password';
        icon.setAttribute('data-lucide', 'eye');
    }
    lucide.createIcons();
}

</script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,400;0,500;0,600;0,700;0,800&family=Inter:wght@400;500;600&display=swap');
        *, body { font-family: 'Inter', system-ui, sans-serif; }
        h1, h2, h3, .font-heading { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }

        :root {
            --primary: #C2410C;
            --primary-hover: #9A3412;
            --primary-soft: #FFEDD5;
            --accent: #F59F00;
            --sidebar-bg: #2B1F18;
            --faint: #8A7566;
            --bg: #FFF8F0;
            --surface: #FFFFFF;
            --border: #F0E2D2;
            --text: #1F1A17;
            --text-muted: #6B5E55;
        }

        /* Field: satu gaya untuk semua input, focus state nyata */
        .fld {
            width: 100%; padding: 10px 14px; border-radius: 8px;
            border: 1px solid var(--border); background: var(--surface);
            color: var(--text); font-size: 14px;
            transition: border-color .15s, box-shadow .15s;
        }
        .fld::placeholder { color: var(--faint); }
        .fld:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(194,65,12,.14); }
        .fld--icon { padding-left: 38px; }

        /* Pemilih peran: satu sinyal untuk state terpilih; border tetap 1px supaya tidak bergeser */
        .role-card {
            display: flex; align-items: center; gap: 8px;
            padding: 10px 12px; border-radius: 8px;
            border: 1px solid var(--border); background: var(--surface);
            cursor: pointer; user-select: none;
            transition: border-color .15s, background-color .15s;
        }
        .role-card:hover { border-color: #D9C4AE; }
        .role-card:has(input:checked) { border-color: var(--primary); background: var(--primary-soft); }
        .role-card:has(input:focus-visible) { box-shadow: 0 0 0 3px rgba(194,65,12,.16); }
        .role-card__icon { color: var(--text-muted); display: flex; }
        .role-card__label { font-size: 13px; font-weight: 600; color: var(--text); }
        .role-card:has(input:checked) .role-card__icon,
        .role-card:has(input:checked) .role-card__label { color: var(--primary); }

        /* Password strength bar */
        .strength-bar { height: 4px; border-radius: 2px; transition: width .3s, background .3s; }

        /* Toast */
        .toast { animation: slideIn .3s ease; }
        @keyframes slideIn { from { opacity:0; transform:translateY(-8px); } to { opacity:1; transform:translateY(0); } }
    </style>
</head>
<body class="min-h-screen flex" style="background:var(--bg)">

    <!-- Desktop: Kolom Kiri — Brand Panel -->
    <div class="hidden lg:flex flex-col justify-between w-[420px] shrink-0 p-10"
         style="background:var(--sidebar-bg)">

        <!-- Logo + Nama -->
        <div>
            <div class="flex items-center gap-3 mb-12">
                <?php if (!empty($restaurantLogo) && file_exists(__DIR__ . '/' . $restaurantLogo)): ?>
                    <div class="w-11 h-11 rounded-xl bg-white/10 overflow-hidden flex items-center justify-center shrink-0">
                        <img src="<?= e($restaurantLogo) ?>" alt="" class="w-full h-full object-contain p-1">
                    </div>
                <?php else: ?>
                    <div class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 bg-white/10">
                        <i data-lucide="utensils-crossed" class="w-5 h-5" style="color:var(--accent)"></i>
                    </div>
                <?php endif; ?>
                <div>
                    <div class="font-heading font-bold text-white text-sm"><?= e($restaurantName) ?></div>
                    <div class="text-xs" style="color:#F59F00">KONTIVA Analytics</div>
                </div>
            </div>

            <div class="space-y-6">
                <h2 class="font-heading font-extrabold text-[2rem] leading-[1.15]" style="color:#fff;text-wrap:balance">
                    Pantau pengunjung<br>
                    <span style="color:var(--accent)">secara real-time</span>
                </h2>
                <p class="text-sm leading-relaxed" style="color:#a89080">
                    Sistem penghitung pengunjung berbasis CCTV & AI untuk membantu Anda memahami pola kunjungan dan mengoptimalkan operasional restoran.
                </p>
            </div>

            <!-- Feature list -->
            <div class="mt-10 space-y-3">
                <?php foreach ([
                    ['bar-chart-3', 'Dashboard ringkasan pengunjung real-time'],
                    ['shield-check', 'Data privasi — tidak menyimpan foto wajah'],
                    ['file-text', 'Ekspor laporan PDF otomatis'],
                    ['activity', 'Monitoring kesehatan sistem CCTV'],
                ] as [$icon, $text]): ?>
                <div class="flex items-center gap-3 text-sm" style="color:#C0A090">
                    <i data-lucide="<?= $icon ?>" class="w-4 h-4 shrink-0" style="color:var(--accent)"></i>
                    <?= $text ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Footer brand -->
        <div class="text-xs" style="color:#A89080">
            © <?= date('Y') ?> <?= e($restaurantName) ?> &middot; UU PDP No. 27/2022
        </div>
    </div>

    <!-- Kolom Kanan — Form Login -->
    <div class="flex-1 flex items-center justify-center p-6 lg:p-12">
        <div class="w-full max-w-md">

            <!-- Mobile: Brand -->
            <div class="lg:hidden text-center mb-8">
                <?php if (!empty($restaurantLogo) && file_exists(__DIR__ . '/' . $restaurantLogo)): ?>
                <div class="inline-flex w-14 h-14 rounded-xl mb-3 overflow-hidden bg-white">
                    <img src="<?= e($restaurantLogo) ?>" alt="" class="w-full h-full object-contain p-1.5">
                </div>
                <?php else: ?>
                <div class="inline-flex items-center justify-center w-14 h-14 rounded-xl mb-3" style="background:var(--primary)">
                    <i data-lucide="utensils-crossed" class="w-7 h-7 text-white"></i>
                </div>
                <?php endif; ?>
                <h1 class="font-heading font-black text-2xl" style="color:var(--text)"><?= e($restaurantName) ?></h1>
                <p class="text-sm mt-1" style="color:var(--text-muted)">KONTIVA — Sistem Analitik Pengunjung</p>
            </div>

            <!-- Notif sistem -->
            <?php if ($notif): ?>
            <div class="toast flex items-center gap-3 p-3.5 rounded-2xl mb-5 text-sm border
                <?= $notif['type'] === 'warn' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-blue-50 border-blue-200 text-blue-800' ?>">
                <i data-lucide="<?= $notif['type'] === 'warn' ? 'alert-triangle' : 'info' ?>" class="w-4 h-4 shrink-0"></i>
                <span><?= e($notif['text']) ?></span>
            </div>
            <?php endif; ?>

            <!-- Error -->
            <?php if ($error): ?>
            <div class="toast flex items-center gap-3 p-3.5 rounded-2xl mb-5 text-sm border bg-red-50 border-red-200 text-red-700">
                <i data-lucide="x-circle" class="w-4 h-4 shrink-0"></i>
                <span><?= e($error) ?></span>
            </div>
            <?php endif; ?>

            <!-- Form Card -->
            <div class="rounded-2xl p-6 border" style="background:var(--surface);border-color:var(--border);box-shadow:0 1px 2px rgba(31,26,23,.04),0 12px 32px -16px rgba(31,26,23,.18)">
                <h2 class="font-heading font-bold text-lg mb-1" style="color:var(--text);text-wrap:balance">Masuk ke sistem</h2>
                <p class="text-sm mb-6" style="color:var(--text-muted)">Pilih peran akun, lalu masukkan kredensial.</p>

                <form method="POST" id="loginForm" class="space-y-4" novalidate>
                    <?= csrf_field() ?>

                    <!-- Pemilihan Role -->
                    <div>
                        <span class="block text-xs font-semibold mb-2" style="color:var(--text)">Masuk sebagai</span>
                        <div class="grid grid-cols-3 gap-2">
                            <?php foreach ([
                                ['owner',     'Owner',  'store'],
                                ['kasir',     'Admin',  'receipt'],
                                ['developer', 'Tim IT', 'monitor'],
                            ] as [$val, $lbl, $icon]): ?>
                            <label class="role-card">
                                <input type="radio" name="role_selected" value="<?= $val ?>" class="sr-only"
                                       <?= $selectedRole === $val ? 'checked' : '' ?>>
                                <span class="role-card__icon"><i data-lucide="<?= $icon ?>" class="w-4 h-4"></i></span>
                                <span class="role-card__label"><?= $lbl ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Email / Username -->
                    <div>
                        <label for="identifier" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">
                            Email atau Username
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5" style="color:var(--text-muted)">
                                <i data-lucide="user" class="w-4 h-4"></i>
                            </span>
                            <input type="text" id="identifier" name="identifier"
                                   value="<?= $filledIdentifier ?>"
                                   autocomplete="username"
                                   placeholder="email@domain.com atau username"
                                   class="fld fld--icon" required>
                        </div>
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">
                            Password
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5" style="color:var(--text-muted)">
                                <i data-lucide="lock" class="w-4 h-4"></i>
                            </span>
                            <input type="password" id="password" name="password"
                                   autocomplete="current-password"
                                   placeholder="••••••••"
                                   class="fld fld--icon" style="padding-right:44px" required>
                            <button type="button" onclick="togglePassword()"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5 transition-colors"
                                    style="color:var(--text-muted)"
                                    aria-label="Tampilkan/sembunyikan password">
                                <i data-lucide="eye" class="w-4 h-4" id="eyeIcon"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Tombol Masuk -->
                    <button type="submit" id="btnSubmit" class="k-btn k-btn--primary w-full" style="padding:11px 16px">
                        <i data-lucide="log-in" class="w-4 h-4"></i>
                        <span>Masuk</span>
                    </button>

                    <!-- Link Register -->
                    <p class="text-center text-sm pt-1" style="color:var(--text-muted)">
                        Belum punya akun?
                        <a href="register.php" class="font-semibold underline-offset-2 hover:underline" style="color:var(--primary)">Daftar</a>
                    </p>
                </form>
            </div>

            <!-- Footer -->
            <p class="text-center text-xs mt-6" style="color:var(--text-muted)">
                Data bersifat agregat — tidak menyimpan citra pengunjung (UU PDP No. 27/2022)
            </p>
        </div>
    </div>

<script>
lucide.createIcons();

// Toggle password visibility
function togglePassword() {
    const inp = document.getElementById('password');
    const icon = document.getElementById('eyeIcon');
    if (inp.type === 'password') {
        inp.type = 'text';
        icon.setAttribute('data-lucide', 'eye-off');
    } else {
        inp.type = 'password';
        icon.setAttribute('data-lucide', 'eye');
    }
    lucide.createIcons();
}

// Ubah warna tombol submit sesuai role yang dipilih
document.querySelectorAll('input[name="role_selected"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const btn = document.getElementById('btnSubmit');
        if (this.value === 'developer') {
            btn.style.background = '#4263EB';
            btn.style.boxShadow = '0 4px 14px rgba(66,99,235,.3)';
        } else {
            btn.style.background = 'var(--primary)';
            btn.style.boxShadow = '0 4px 14px rgba(232,89,12,.25)';
        }
    });
});

// Jalankan sekali untuk state awal
document.querySelector('input[name="role_selected"]:checked')?.dispatchEvent(new Event('change'));

// Focus styling
document.querySelectorAll('input[type="text"],input[type="email"],input[type="password"]').forEach(inp => {
    inp.addEventListener('focus', () => inp.style.borderColor = '#E8590C');
    inp.addEventListener('blur', () => inp.style.borderColor = '#F0E2D2');
});
</script>
</body>
</html>
