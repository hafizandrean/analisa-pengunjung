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

// Pendaftaran mandiri ditutup untuk pemakaian produksi: akun dibuat pengelola
// sistem. Buka lagi dengan REGISTER_OPEN=1 di .env (mis. saat development).
if (getenv('REGISTER_OPEN') !== '1') {
    header('Location: /login.php?pesan=registrasi_tutup');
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

// --- Tampilan: kerangka sama dengan login, beda field & teks heading ---
try { $restaurantLogo = $restaurantLogo ?? getSetting('restaurant_logo', ''); }
catch (Exception $e) { $restaurantLogo = ''; }

$authTitle    = 'Daftar';
$authHeadline = 'Catat siapa yang datang, tanpa buku tamu.';
$authName     = $restaurantName;
$authLogo     = $restaurantLogo;
$authAlerts   = [];
if (!empty($errors['_global'])) $authAlerts[] = ['type' => 'error', 'text' => $errors['_global']];

$roles = [
    ['owner',     'Owner',  'Lihat pengunjung dan unduh laporan'],
    ['kasir',     'Admin',  'Pantau pengunjung hari ini dan riwayat'],
    ['developer', 'Tim IT', 'Kelola kamera, akun, log, dan pengaturan'],
];

ob_start();
if ($success): ?>
    <h1 class="auth__title">Akun dibuat</h1>
    <p class="auth__intro">Masuk dengan email dan password yang baru Anda isi.</p>
    <a href="login.php" class="k-btn k-btn--primary k-btn--block" style="margin-top:20px">Ke halaman masuk</a>
<?php else: ?>
<h1 class="auth__title">Daftar akun</h1>
<p class="auth__intro">Isi peran, email, dan password. Nama lengkap bisa dilengkapi nanti di Profil.</p>

<form method="POST" novalidate data-busy>
    <?= csrf_field() ?>

    <div class="auth__field">
        <span class="k-label" id="roleLabel">Daftar sebagai</span>
        <div class="k-radio-list" role="radiogroup" aria-labelledby="roleLabel">
            <?php foreach ($roles as [$val, $lbl, $desc]): ?>
            <label class="k-radio">
                <input type="radio" name="role" value="<?= $val ?>" <?= $role === $val ? 'checked' : '' ?>>
                <span>
                    <span class="k-radio__label"><?= $lbl ?></span>
                    <span class="k-radio__desc"><?= $desc ?></span>
                </span>
            </label>
            <?php endforeach; ?>
        </div>
        <?php if (!empty($errors['role'])): ?>
        <p class="auth__error"><?= e($errors['role']) ?></p>
        <?php endif; ?>
    </div>

    <div class="auth__field">
        <label for="email" class="k-label">Email</label>
        <input type="email" id="email" name="email" autocomplete="email" autocapitalize="none"
               spellcheck="false" required value="<?= e($email) ?>"
               class="k-input <?= !empty($errors['email']) ? 'k-input--err' : '' ?>"
               placeholder="nama@email.com">
        <?php if (!empty($errors['email'])): ?>
        <p class="auth__error"><?= e($errors['email']) ?></p>
        <?php endif; ?>
    </div>

    <div class="auth__field">
        <div class="auth__labelrow">
            <label for="reg_password" class="k-label" style="margin-bottom:0">Password</label>
            <button type="button" class="auth__pwbtn" data-pw-toggle="reg_password"
                    aria-pressed="false" aria-controls="reg_password">Tampilkan</button>
        </div>
        <input type="password" id="reg_password" name="password" autocomplete="new-password" required
               class="k-input <?= !empty($errors['password']) ? 'k-input--err' : '' ?>"
               aria-describedby="strengthText" oninput="updateStrength(this.value)">
        <div class="auth__meter"><div id="strengthBar" class="auth__meter-fill"></div></div>
        <p id="strengthText" class="auth__hint">Minimal 8 karakter, campur huruf dan angka.</p>
        <?php if (!empty($errors['password'])): ?>
        <p class="auth__error"><?= e($errors['password']) ?></p>
        <?php endif; ?>
    </div>

    <div class="auth__field">
        <div class="auth__labelrow">
            <label for="password_confirm" class="k-label" style="margin-bottom:0">Ulangi password</label>
            <button type="button" class="auth__pwbtn" data-pw-toggle="password_confirm"
                    aria-pressed="false" aria-controls="password_confirm">Tampilkan</button>
        </div>
        <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required
               class="k-input <?= !empty($errors['password_confirm']) ? 'k-input--err' : '' ?>">
        <?php if (!empty($errors['password_confirm'])): ?>
        <p class="auth__error"><?= e($errors['password_confirm']) ?></p>
        <?php endif; ?>
    </div>

    <button type="submit" class="k-btn k-btn--primary k-btn--block"
            style="margin-top:20px" data-busy-label="Mendaftar…">Daftar</button>
</form>
<?php endif;
$authBody = ob_get_clean();

$authSwitch = $success ? '' :
    '<p class="auth__switch">Sudah punya akun? <a href="login.php">Masuk</a></p>';

$authScript = <<<'JS'
function updateStrength(val) {
    var bar = document.getElementById('strengthBar');
    var txt = document.getElementById('strengthText');
    if (!bar || !txt) return;
    var score = 0;
    if (val.length >= 8) score++;
    if (/[a-z]/.test(val) && /[A-Z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^a-zA-Z0-9]/.test(val)) score++;
    var step = val.length === 0 ? 0 : Math.min(score, 4);
    bar.className = 'auth__meter-fill ' + (step === 0 ? '' : step <= 2 ? 'is-weak' : step === 3 ? 'is-mid' : 'is-strong');
    bar.style.width = (val.length === 0 ? 0 : step * 25) + '%';
    txt.textContent = val.length === 0 ? 'Minimal 8 karakter, campur huruf dan angka.'
        : ['Lemah', 'Lemah', 'Sedang', 'Kuat', 'Sangat kuat'][step];
}
JS;

require __DIR__ . '/includes/auth_layout.php';
