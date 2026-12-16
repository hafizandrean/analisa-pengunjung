<?php
/**
 * it.php — Jalur Login Tersembunyi Khusus Tim IT (developer)
 * Memerlukan parameter kunci ?k=... yang cocok dengan IT_ACCESS_KEY di .env.
 * Tanpa kunci valid, mengembalikan halaman 404 standar agar jalur tetap tersembunyi.
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

$expectedKey = trim((string)(getenv('IT_ACCESS_KEY') ?: ''));
$providedKey = trim((string)($_GET['k'] ?? ''));

if ($expectedKey === '' || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(404);
    include __DIR__ . '/404.php';
    exit;
}

kontiva_session_start();
if (!empty($_SESSION['user'])) {
    $role = $_SESSION['user']['role'] ?? 'kasir';
    header('Location: ' . ($role === 'developer' ? 'system.php' : 'index.php'));
    exit;
}

$error = '';
$filledIdentifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();

    $identifier       = trim($_POST['identifier'] ?? '');
    $password         = $_POST['password'] ?? '';
    $filledIdentifier = htmlspecialchars($identifier, ENT_QUOTES, 'UTF-8');

    if ($identifier === '' || $password === '') {
        $error = 'Email/username dan password wajib diisi.';
    } else {
        $ip = get_client_ip();
        if (check_rate_limit($identifier, $ip)) {
            $error = 'Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.';
        } else {
            try {
                $pdo = getDBConnection();
                $stmt = $pdo->prepare(
                    "SELECT * FROM users WHERE (email = ? OR username = ?) AND is_active = 1 LIMIT 1"
                );
                $stmt->execute([$identifier, $identifier]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password_hash']) && ($user['role'] ?? '') === 'developer') {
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

                    try {
                        $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
                    } catch (Exception $e) {}

                    $redirect = $_GET['redirect'] ?? 'system.php';
                    if (!preg_match('/^[a-zA-Z0-9_\-\.\/]+\.php$/', $redirect)) {
                        $redirect = 'system.php';
                    }
                    header('Location: ' . $redirect);
                    exit;
                }

                record_login_attempt($identifier, $ip, false);
                $error = 'Kredensial tidak valid.';
            } catch (Exception $e) {
                error_log('[KONTIVA] IT login error: ' . $e->getMessage());
                $error = 'Terjadi kesalahan sistem. Silakan coba lagi.';
            }
        }
    }
}

try {
    $restaurantName = getSetting('restaurant_name', 'Ayam Bang Jungko');
    $restaurantLogo = getSetting('restaurant_logo', '');
} catch (Exception $e) {
    $restaurantName = 'Ayam Bang Jungko';
    $restaurantLogo = '';
}

$authTitle    = 'Akses Tim IT';
$authHeadline = 'Pemeliharaan & pemantauan sistem KONTIVA.';
$authName     = $restaurantName;
$authLogo     = $restaurantLogo;
$authAlerts   = [];
if ($error !== '') {
    $authAlerts[] = ['type' => 'error', 'text' => $error];
}

$actionUrl = 'it.php?k=' . urlencode($providedKey);
if (!empty($_GET['redirect'])) {
    $actionUrl .= '&redirect=' . urlencode((string)$_GET['redirect']);
}

ob_start(); ?>
<h1 class="auth__title">Akses Tim IT</h1>
<p class="auth__intro">Masukkan akun Tim IT untuk masuk ke panel sistem.</p>

<form method="POST" action="<?= e($actionUrl) ?>" id="itLoginForm" novalidate data-busy>
    <?= csrf_field() ?>

    <div class="auth__field">
        <label for="identifier" class="k-label">Email atau username</label>
        <input type="text" id="identifier" name="identifier"
               value="<?= $filledIdentifier ?>"
               autocomplete="username" autocapitalize="none" spellcheck="false"
               placeholder="dev@kontiva.local" class="k-input" required>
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

$authSwitch = '<p class="auth__switch"><a href="login.php">Kembali ke login utama</a></p>';

require __DIR__ . '/includes/auth_layout.php';
