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
            --primary: #E8590C;
            --primary-hover: #C2410C;
            --primary-soft: #FFE8CC;
            --accent: #F59F00;
            --bg: #FFF8F0;
            --surface: #FFFFFF;
            --border: #F0E2D2;
            --text: #1F1A17;
            --text-muted: #6B5E55;
        }

        .role-card { transition: all .2s ease; cursor: pointer; }
        .role-card:has(input:checked) {
            border-color: var(--primary) !important;
            background: #FFF3EB !important;
            box-shadow: 0 0 0 3px rgba(232,89,12,.12);
        }
        .role-card:has(input[value="developer"]:checked) {
            border-color: #4263EB !important;
            background: #EEF2FF !important;
            box-shadow: 0 0 0 3px rgba(66,99,235,.12);
        }

        /* Password strength bar */
        .strength-bar { height: 4px; border-radius: 2px; transition: width .3s, background .3s; }

        /* Toast */
        .toast { animation: slideIn .3s ease; }
        @keyframes slideIn { from { opacity:0; transform:translateY(-8px); } to { opacity:1; transform:translateY(0); } }
    </style>
</head>
<body class="min-h-screen flex" style="background:var(--bg)">

    <!-- Desktop: Kolom Kiri — Brand Panel -->
    <div class="hidden lg:flex flex-col justify-between w-[420px] shrink-0 p-10 relative overflow-hidden"
         style="background:linear-gradient(145deg, #2B1F18 0%, #1a1210 100%)">
        <!-- Dekorasi -->
        <div class="absolute top-0 right-0 w-64 h-64 rounded-full opacity-10"
             style="background:radial-gradient(circle, var(--primary), transparent); transform:translate(30%,-30%)"></div>
        <div class="absolute bottom-0 left-0 w-48 h-48 rounded-full opacity-10"
             style="background:radial-gradient(circle, var(--accent), transparent); transform:translate(-30%,30%)"></div>

        <!-- Logo + Nama -->
        <div>
            <div class="flex items-center gap-3 mb-12">
                <?php if (!empty($restaurantLogo) && file_exists(__DIR__ . '/' . $restaurantLogo)): ?>
                    <div class="w-12 h-12 rounded-2xl bg-white/10 overflow-hidden flex items-center justify-center">
                        <img src="<?= e($restaurantLogo) ?>" alt="Logo" class="w-full h-full object-contain p-1">
                    </div>
                <?php else: ?>
                    <div class="w-12 h-12 rounded-2xl flex items-center justify-center text-2xl font-bold"
                         style="background:linear-gradient(135deg, var(--accent), var(--primary))">🍗</div>
                <?php endif; ?>
                <div>
                    <div class="font-heading font-bold text-white text-sm"><?= e($restaurantName) ?></div>
                    <div class="text-xs" style="color:#F59F00">KONTIVA Analytics</div>
                </div>
            </div>

            <div class="space-y-6">
                <h2 class="font-heading font-black text-4xl leading-tight" style="color:#fff">
                    Pantau Pengunjung<br>
                    <span style="color:var(--accent)">Secara Real-time</span>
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
                <div class="flex items-center gap-3 text-sm" style="color:#c0a090">
                    <i data-lucide="<?= $icon ?>" class="w-4 h-4 shrink-0" style="color:var(--accent)"></i>
                    <?= $text ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Footer brand -->
        <div class="text-xs" style="color:#5a4030">
            © <?= date('Y') ?> <?= e($restaurantName) ?> • UU PDP No. 27/2022
        </div>
    </div>

    <!-- Kolom Kanan — Form Login -->
    <div class="flex-1 flex items-center justify-center p-6 lg:p-12">
        <div class="w-full max-w-md">

            <!-- Mobile: Brand -->
            <div class="lg:hidden text-center mb-8">
                <div class="inline-flex items-center justify-center w-16 h-16 rounded-3xl text-3xl mb-3"
                     style="background:linear-gradient(135deg, var(--accent), var(--primary))">🍗</div>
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
            <div class="rounded-3xl p-7 shadow-xl border" style="background:var(--surface);border-color:var(--border)">
                <h2 class="font-heading font-bold text-xl mb-1" style="color:var(--text)">Masuk ke Sistem</h2>
                <p class="text-xs mb-6" style="color:var(--text-muted)">Pilih peran Anda, lalu masukkan kredensial.</p>

                <form method="POST" id="loginForm" class="space-y-5" novalidate>
                    <?= csrf_field() ?>

                    <!-- Pemilihan Role -->
                    <div>
                        <label class="block text-xs font-semibold mb-2" style="color:var(--text)">Masuk sebagai</label>
                        <div class="grid grid-cols-3 gap-2.5">
                            <!-- Owner -->
                            <label class="role-card flex flex-col items-center gap-2 p-3 rounded-2xl border-2 cursor-pointer select-none"
                                   style="border-color:var(--border)">
                                <input type="radio" name="role_selected" value="owner" class="sr-only"
                                       <?= $selectedRole === 'owner' ? 'checked' : '' ?>>
                                <div class="w-9 h-9 rounded-xl flex items-center justify-center"
                                     style="background:var(--primary-soft)">
                                    <i data-lucide="store" class="w-4 h-4" style="color:var(--primary)"></i>
                                </div>
                                <div class="text-center">
                                    <div class="font-heading font-bold text-xs" style="color:var(--text)">Owner</div>
                                    <div class="text-[10px] mt-0.5 leading-tight" style="color:var(--text-muted)">Data &amp; laporan</div>
                                </div>
                            </label>

                            <!-- Admin (kasir) -->
                            <label class="role-card flex flex-col items-center gap-2 p-3 rounded-2xl border-2 cursor-pointer select-none"
                                   style="border-color:var(--border)">
                                <input type="radio" name="role_selected" value="kasir" class="sr-only"
                                       <?= $selectedRole === 'kasir' ? 'checked' : '' ?>>
                                <div class="w-9 h-9 rounded-xl flex items-center justify-center"
                                     style="background:var(--primary-soft)">
                                    <i data-lucide="receipt" class="w-4 h-4" style="color:var(--primary)"></i>
                                </div>
                                <div class="text-center">
                                    <div class="font-heading font-bold text-xs" style="color:var(--text)">Admin</div>
                                    <div class="text-[10px] mt-0.5 leading-tight" style="color:var(--text-muted)">Pantau CCTV</div>
                                </div>
                            </label>

                            <!-- Tim IT (developer) -->
                            <label class="role-card flex flex-col items-center gap-2 p-3 rounded-2xl border-2 cursor-pointer select-none"
                                   style="border-color:var(--border)">
                                <input type="radio" name="role_selected" value="developer" class="sr-only"
                                       <?= $selectedRole === 'developer' ? 'checked' : '' ?>>
                                <div class="w-9 h-9 rounded-xl flex items-center justify-center bg-indigo-100">
                                    <i data-lucide="monitor" class="w-4 h-4 text-indigo-600"></i>
                                </div>
                                <div class="text-center">
                                    <div class="font-heading font-bold text-xs" style="color:var(--text)">Tim IT</div>
                                    <div class="text-[10px] mt-0.5 leading-tight" style="color:var(--text-muted)">Sistem</div>
                                </div>
                            </label>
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
                                   class="w-full pl-10 pr-4 py-2.5 rounded-xl border text-sm focus:outline-none transition-all"
                                   style="background:#FAFAF9;border-color:var(--border);color:var(--text)"
                                   required>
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
                                   class="w-full pl-10 pr-11 py-2.5 rounded-xl border text-sm focus:outline-none transition-all"
                                   style="background:#FAFAF9;border-color:var(--border);color:var(--text)"
                                   required>
                            <button type="button" onclick="togglePassword()"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5 transition-colors"
                                    style="color:var(--text-muted)"
                                    aria-label="Tampilkan/sembunyikan password">
                                <i data-lucide="eye" class="w-4 h-4" id="eyeIcon"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Tombol Masuk -->
                    <button type="submit" id="btnSubmit"
                            class="w-full py-3 rounded-2xl text-white font-heading font-semibold text-sm flex items-center justify-center gap-2 transition-all shadow-md"
                            style="background:var(--primary)">
                        <i data-lucide="log-in" class="w-4 h-4"></i>
                        <span>Masuk</span>
                    </button>

                    <!-- Link Register -->
                    <p class="text-center text-xs" style="color:var(--text-muted)">
                        Belum punya akun?
                        <a href="register.php" class="font-semibold transition-colors" style="color:var(--primary)">Daftar dengan kode undangan</a>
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
