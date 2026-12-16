<?php
/**
 * profile.php — Profil Akun Pengguna
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
$user = require_login();

$pageTitle = 'Profil Akun';
$success   = '';
$error     = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf();
    $action = $_POST['action'] ?? '';
    $pdo    = getDBConnection();

    if ($action === 'update_name') {
        $nama = trim($_POST['nama_lengkap'] ?? '');
        if (mb_strlen($nama) < 2) {
            $error = 'Nama minimal 2 karakter.';
        } else {
            $pdo->prepare("UPDATE users SET full_name = ?, nama_lengkap = ? WHERE id = ?")
                ->execute([$nama, $nama, $user['id']]);
            $_SESSION['user']['full_name'] = $nama;
            $user['full_name'] = $nama;
            $success = 'Nama berhasil diperbarui.';
        }
    }

    if ($action === 'change_password') {
        $oldPass     = $_POST['old_password']     ?? '';
        $newPass     = $_POST['new_password']     ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';
        $dbStmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
        $dbStmt->execute([$user['id']]);
        $dbUser = $dbStmt->fetch();

        if (!$dbUser || !password_verify($oldPass, $dbUser['password_hash'])) {
            $error = 'Password lama tidak benar.';
        } elseif (strlen($newPass) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } elseif (!preg_match('/[a-zA-Z]/', $newPass) || !preg_match('/[0-9]/', $newPass)) {
            $error = 'Password harus mengandung huruf dan angka.';
        } elseif ($newPass !== $confirmPass) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            $hash = password_hash($newPass, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hash, $user['id']]);
            // Log
            try {
                $pdo->prepare("INSERT INTO log_sistem (level, sumber, pesan) VALUES ('INFO', 'auth', ?)")
                    ->execute(["Password diubah oleh: " . ($user['username'] ?? $user['email'])]);
            } catch(Exception $e) {}
            $success = 'Password berhasil diubah.';
        }
    }
}

$pdo    = getDBConnection();
$dbStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$dbStmt->execute([$user['id']]);
$userData = $dbStmt->fetch() ?: $user;

include __DIR__ . '/includes/header.php';
?>

<div class="k-page-header">
    <div>
        <div class="k-page-header__eyebrow">Nama tampilan dan keamanan akun</div>
        <h1 class="k-page-header__title">Profil akun</h1>
    </div>
</div>

<?php if ($success): ?>
<div class="k-alert k-alert--success" role="status"><?= e($success) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="k-alert k-alert--error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
    <div class="k-panel">
        <div class="k-panel__head"><div class="k-panel__title">Nama tampilan</div></div>
        <div class="k-panel__body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_name">
                <div>
                    <label class="k-label" for="pName">Nama lengkap</label>
                    <input type="text" id="pName" name="nama_lengkap" class="k-input"
                           value="<?= e($userData['full_name'] ?? $userData['nama_lengkap'] ?? '') ?>"
                           placeholder="Nama lengkap Anda" required>
                </div>
                <div style="margin-top:14px">
                    <label class="k-label" for="pEmail">Email</label>
                    <input type="text" id="pEmail" class="k-input" value="<?= e($userData['email'] ?? '') ?>"
                           disabled style="opacity:.65;cursor:not-allowed">
                    <p class="auth__hint">Email tidak dapat diubah dari sini.</p>
                </div>
                <button type="submit" class="k-btn k-btn--primary" style="margin-top:16px">Simpan nama</button>
            </form>
        </div>
    </div>

    <div class="k-panel">
        <div class="k-panel__head"><div class="k-panel__title">Ganti password</div></div>
        <div class="k-panel__body">
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">
                <div>
                    <label class="k-label" for="pOld">Password lama</label>
                    <input type="password" id="pOld" name="old_password" class="k-input" autocomplete="current-password" required>
                </div>
                <div style="margin-top:14px">
                    <label class="k-label" for="pNew">Password baru</label>
                    <input type="password" id="pNew" name="new_password" class="k-input" autocomplete="new-password"
                           placeholder="Min. 8 karakter, huruf + angka" required>
                </div>
                <div style="margin-top:14px">
                    <label class="k-label" for="pConfirm">Ulangi password baru</label>
                    <input type="password" id="pConfirm" name="confirm_password" class="k-input" autocomplete="new-password" required>
                </div>
                <button type="submit" class="k-btn k-btn--primary" style="margin-top:16px">Ubah password</button>
            </form>
        </div>
    </div>
</div>

<div class="k-panel" style="margin-top:12px">
    <div class="k-panel__head"><div class="k-panel__title">Informasi akun</div></div>
    <div class="k-panel__body">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div>
                <div class="k-stat-strip__label">Username</div>
                <div class="k-mono" style="font-size:13px"><?= e($userData['username'] ?? '—') ?></div>
            </div>
            <div>
                <div class="k-stat-strip__label">Peran</div>
                <div style="font-size:13px"><?= role_label($userData['role'] ?? 'owner') ?></div>
            </div>
            <div>
                <div class="k-stat-strip__label">Status</div>
                <span class="k-status k-status--on"><span class="k-status__dot"></span>Aktif</span>
            </div>
            <div>
                <div class="k-stat-strip__label">Terdaftar</div>
                <div class="k-mono" style="font-size:13px"><?= date('d/m/Y', strtotime($userData['created_at'] ?? 'now')) ?></div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
