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

<div class="space-y-6">
    <div>
        <h2 class="text-xl font-heading font-bold" style="color:var(--k-text)">Profil Akun</h2>
        <p class="text-sm mt-1" style="color:var(--k-text-muted)">Kelola nama tampilan dan keamanan akun Anda.</p>
    </div>

    <?php if ($success): ?>
    <div class="flex items-center gap-3 p-4 rounded-2xl text-sm"
         style="background:var(--k-success-soft);border:1px solid color-mix(in srgb,var(--k-success) 30%,transparent);color:var(--k-success)">
        <i data-lucide="check-circle" class="w-4 h-4 shrink-0"></i>
        <span><?= e($success) ?></span>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="flex items-center gap-3 p-4 rounded-2xl text-sm"
         style="background:var(--k-danger-soft);border:1px solid color-mix(in srgb,var(--k-danger) 30%,transparent);color:var(--k-danger)">
        <i data-lucide="x-circle" class="w-4 h-4 shrink-0"></i>
        <span><?= e($error) ?></span>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Update Name -->
        <div class="k-card k-card--lg">
            <h3 class="font-heading font-bold text-base mb-4 flex items-center gap-2" style="color:var(--k-text)">
                <i data-lucide="user" class="w-4 h-4" style="color:var(--k-primary)"></i>
                Nama Tampilan
            </h3>
            <form method="POST" class="space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_name">
                <div>
                    <label class="k-label">Nama Lengkap</label>
                    <input type="text" name="nama_lengkap" class="k-input"
                           value="<?= e($userData['full_name'] ?? $userData['nama_lengkap'] ?? '') ?>"
                           placeholder="Nama lengkap Anda" required>
                </div>
                <div>
                    <label class="k-label">Email</label>
                    <input type="text" class="k-input"
                           value="<?= e($userData['email'] ?? '') ?>"
                           disabled style="opacity:.6;cursor:not-allowed">
                    <p class="text-xs mt-1" style="color:var(--k-text-muted)">Email tidak dapat diubah.</p>
                </div>
                <button type="submit" class="k-btn k-btn--primary">
                    <i data-lucide="save" class="w-4 h-4"></i>
                    Simpan Nama
                </button>
            </form>
        </div>

        <!-- Change Password -->
        <div class="k-card k-card--lg">
            <h3 class="font-heading font-bold text-base mb-4 flex items-center gap-2" style="color:var(--k-text)">
                <i data-lucide="lock" class="w-4 h-4" style="color:var(--k-primary)"></i>
                Ganti Password
            </h3>
            <form method="POST" class="space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">
                <div>
                    <label class="k-label">Password Lama</label>
                    <input type="password" name="old_password" class="k-input"
                           placeholder="••••••••" required>
                </div>
                <div>
                    <label class="k-label">Password Baru</label>
                    <input type="password" name="new_password" class="k-input"
                           placeholder="Min. 8 karakter, huruf + angka" required>
                </div>
                <div>
                    <label class="k-label">Konfirmasi Password Baru</label>
                    <input type="password" name="confirm_password" class="k-input"
                           placeholder="Ulangi password baru" required>
                </div>
                <button type="submit" class="k-btn k-btn--primary">
                    <i data-lucide="key" class="w-4 h-4"></i>
                    Ubah Password
                </button>
            </form>
        </div>
    </div>

    <!-- Info Akun -->
    <div class="k-card">
        <h3 class="font-heading font-bold text-sm mb-4" style="color:var(--k-text)">Informasi Akun</h3>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <div>
                <div class="text-xs font-semibold mb-1" style="color:var(--k-text-muted)">Username</div>
                <div class="font-medium font-mono"><?= e($userData['username'] ?? '-') ?></div>
            </div>
            <div>
                <div class="text-xs font-semibold mb-1" style="color:var(--k-text-muted)">Role</div>
                <span class="k-role-badge k-role-badge--<?= e($userData['role'] ?? 'owner') ?>">
                    <?= ($userData['role'] ?? 'owner') === 'owner' ? '👑 Owner' : '💻 Developer' ?>
                </span>
            </div>
            <div>
                <div class="text-xs font-semibold mb-1" style="color:var(--k-text-muted)">Status</div>
                <span class="k-badge k-badge--success">Aktif</span>
            </div>
            <div>
                <div class="text-xs font-semibold mb-1" style="color:var(--k-text-muted)">Terdaftar</div>
                <div class="font-medium"><?= date('d M Y', strtotime($userData['created_at'] ?? 'now')) ?></div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
