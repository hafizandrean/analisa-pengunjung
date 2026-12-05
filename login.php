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
    'registrasi_tutup' => ['type' => 'info', 'text' => 'Pendaftaran mandiri ditutup. Hubungi pengelola sistem bila butuh akun baru.'],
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

// --- Tampilan: satu kerangka auth_layout, halaman hanya mengisi form ---
$authTitle    = 'Masuk';
$authHeadline = 'Berapa orang yang lewat pintu hari ini?';
$authName     = $restaurantName;
$authLogo     = $restaurantLogo;
$authAlerts   = [];
if ($notif) $authAlerts[] = ['type' => 'info',  'text' => $notif['text']];
if ($error) $authAlerts[] = ['type' => 'error', 'text' => $error];

$roles = [
    ['owner',     'Owner',  'Lihat pengunjung dan unduh laporan'],
    ['kasir',     'Admin',  'Pantau pengunjung hari ini dan riwayat'],
    ['developer', 'Tim IT', 'Kelola kamera, akun, log, dan pengaturan'],
];

ob_start(); ?>
<h1 class="auth__title">Masuk</h1>
<p class="auth__intro">Pilih peran, lalu masukkan akun Anda.</p>

<form method="POST" id="loginForm" novalidate data-busy>
    <?= csrf_field() ?>

    <div class="auth__field">
        <span class="k-label" id="roleLabel">Masuk sebagai</span>
        <div class="k-radio-list" role="radiogroup" aria-labelledby="roleLabel">
            <?php foreach ($roles as [$val, $lbl, $desc]): ?>
            <label class="k-radio">
                <input type="radio" name="role_selected" value="<?= $val ?>"
                       <?= $selectedRole === $val ? 'checked' : '' ?>>
                <span>
                    <span class="k-radio__label"><?= $lbl ?></span>
                    <span class="k-radio__desc"><?= $desc ?></span>
                </span>
            </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="auth__field">
        <label for="identifier" class="k-label">Email atau username</label>
        <input type="text" id="identifier" name="identifier"
               value="<?= $filledIdentifier ?>"
               autocomplete="username" autocapitalize="none" spellcheck="false"
               placeholder="nama@email.com" class="k-input" required>
    </div>

    <div class="auth__field">
        <div class="auth__labelrow">
            <label for="password" class="k-label" style="margin-bottom:0">Password</label>
            <button type="button" class="auth__pwbtn" data-pw-toggle="password"
                    aria-pressed="false" aria-controls="password">Tampilkan</button>
        </div>
        <input type="password" id="password" name="password" autocomplete="current-password"
               class="k-input" required>
    </div>

    <button type="submit" class="k-btn k-btn--primary k-btn--block"
            style="margin-top:20px" data-busy-label="Memeriksa…">Masuk</button>
</form>
<?php $authBody = ob_get_clean();

$authSwitch = getenv('REGISTER_OPEN') === '1'
    ? '<p class="auth__switch">Belum punya akun? <a href="register.php">Daftar</a></p>'
    : '';

require __DIR__ . '/includes/auth_layout.php';
