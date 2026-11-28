<?php
/**
 * register.php — Halaman Daftar Akun KONTIVA
 * Memerlukan kode undangan per role (dari .env)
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
$fields  = ['nama_lengkap' => '', 'email' => '', 'username' => '', 'role' => 'owner'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF
    $csrfOk = validate_csrf();

    $fields['nama_lengkap'] = trim($_POST['nama_lengkap'] ?? '');
    $fields['email']        = trim($_POST['email'] ?? '');
    $fields['username']     = trim($_POST['username'] ?? '');
    $fields['role']         = $_POST['role'] ?? 'owner';
    $inviteCode             = trim($_POST['invite_code'] ?? '');
    $password               = $_POST['password'] ?? '';
    $passwordConfirm        = $_POST['password_confirm'] ?? '';

    // Validasi server-side
    if (empty($fields['nama_lengkap'])) {
        $errors['nama_lengkap'] = 'Nama lengkap wajib diisi.';
    } elseif (mb_strlen($fields['nama_lengkap']) < 2) {
        $errors['nama_lengkap'] = 'Nama minimal 2 karakter.';
    }

    if (empty($fields['email'])) {
        $errors['email'] = 'Email wajib diisi.';
    } elseif (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Format email tidak valid.';
    }

    if (empty($fields['username'])) {
        $errors['username'] = 'Username wajib diisi.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $fields['username'])) {
        $errors['username'] = 'Username hanya huruf, angka, underscore (3-30 karakter).';
    }

    if (!in_array($fields['role'], ['owner', 'kasir', 'developer'], true)) {
        $errors['role'] = 'Role tidak valid.';
    }

    // Validasi kode undangan
    $codeByRole = [
        'owner'     => getenv('OWNER_INVITE_CODE') ?: '',
        'kasir'     => getenv('KASIR_INVITE_CODE') ?: '',
        'developer' => getenv('DEVELOPER_INVITE_CODE') ?: '',
    ];
    $expectedCode = $codeByRole[$fields['role']] ?? '';

    if (empty($inviteCode)) {
        $errors['invite_code'] = 'Kode undangan wajib diisi.';
    } elseif (empty($expectedCode) || !hash_equals($expectedCode, $inviteCode)) {
        $errors['invite_code'] = 'Kode undangan tidak valid atau tidak sesuai role.';
    }

    // Validasi password
    if (empty($password)) {
        $errors['password'] = 'Password wajib diisi.';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password minimal 8 karakter.';
    } elseif (!preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Password harus mengandung huruf dan angka.';
    }

    if ($password !== $passwordConfirm) {
        $errors['password_confirm'] = 'Konfirmasi password tidak cocok.';
    }

    // Cek uniqueness di DB
    if (empty($errors)) {
        try {
            $pdo = getDBConnection();

            $stmtEmail = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
            $stmtEmail->execute([$fields['email']]);
            if ((int)$stmtEmail->fetchColumn() > 0) {
                $errors['email'] = 'Email sudah terdaftar.';
            }

            $stmtUser = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
            $stmtUser->execute([$fields['username']]);
            if ((int)$stmtUser->fetchColumn() > 0) {
                $errors['username'] = 'Username sudah dipakai.';
            }
        } catch (Exception $e) {
            $errors['_global'] = 'Terjadi kesalahan sistem. Coba lagi.';
        }
    }

    // Simpan jika tidak ada error
    if (empty($errors)) {
        try {
            $pdo = getDBConnection();
            $id  = 'usr-' . uniqid();
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

            $pdo->prepare(
                "INSERT INTO users (id, email, username, password_hash, full_name, nama_lengkap, role)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $id,
                $fields['email'],
                $fields['username'],
                $hash,
                $fields['nama_lengkap'],
                $fields['nama_lengkap'],
                $fields['role'],
            ]);

            // Log
            try {
                $pdo->prepare(
                    "INSERT INTO log_sistem (level, sumber, pesan) VALUES ('INFO', 'auth', ?)"
                )->execute(["Akun baru terdaftar: " . $fields['username'] . " (" . $fields['role'] . ")"]);
            } catch(Exception $e) {}

            $success = true;
            $fields  = ['nama_lengkap' => '', 'email' => '', 'username' => '', 'role' => 'owner'];
        } catch (Exception $e) {
            $errors['_global'] = 'Gagal mendaftarkan akun: ' . $e->getMessage();
        }
    }
}

try {
    $restaurantName = getSetting('restaurant_name', 'Ayam Bang Jungko');
} catch(Exception $e) {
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
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600&display=swap');
        *, body { font-family: 'Inter', system-ui, sans-serif; }
        h1, h2, h3, .font-heading { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
        :root {
            --primary: #E8590C; --primary-hover: #C2410C; --primary-soft: #FFE8CC;
            --accent: #F59F00; --bg: #FFF8F0; --surface: #FFFFFF;
            --border: #F0E2D2; --text: #1F1A17; --text-muted: #6B5E55;
        }
        .role-card { transition: all .2s; cursor: pointer; }
        .role-card:has(input:checked) { border-color: var(--primary) !important; background:#FFF3EB !important; box-shadow:0 0 0 3px rgba(232,89,12,.12); }
        .role-card:has(input[value="developer"]:checked) { border-color: #4263EB !important; background:#EEF2FF !important; box-shadow:0 0 0 3px rgba(66,99,235,.12); }
        .input-err { border-color:#E03131 !important; }
        .input-field { background:#FAFAF9;border-color:var(--border);color:var(--text);transition:border-color .2s; }
        .input-field:focus { outline:none; border-color:var(--primary); }
        .strength-bar { height:4px; border-radius:2px; transition: width .3s, background .3s; }
        @media(prefers-reduced-motion:reduce){*{transition-duration:.01ms !important;}}
    </style>
</head>
<body class="min-h-screen flex" style="background:var(--bg)">

    <!-- Desktop Left Panel -->
    <div class="hidden lg:flex flex-col justify-between w-[380px] shrink-0 p-10 relative overflow-hidden"
         style="background:linear-gradient(145deg, #2B1F18 0%, #1a1210 100%)">
        <div class="absolute top-0 right-0 w-64 h-64 rounded-full opacity-10"
             style="background:radial-gradient(circle,var(--primary),transparent);transform:translate(30%,-30%)"></div>

        <div>
            <div class="flex items-center gap-3 mb-12">
                <div class="w-12 h-12 rounded-2xl flex items-center justify-center text-2xl"
                     style="background:linear-gradient(135deg,var(--accent),var(--primary))">🍗</div>
                <div>
                    <div class="font-heading font-bold text-white text-sm"><?= e($restaurantName) ?></div>
                    <div class="text-xs" style="color:#F59F00">KONTIVA Analytics</div>
                </div>
            </div>
            <h2 class="font-heading font-black text-3xl leading-tight text-white mb-4">
                Bergabung<br>dengan <span style="color:var(--accent)">KONTIVA</span>
            </h2>
            <p class="text-sm leading-relaxed" style="color:#a89080">
                Pendaftaran memerlukan kode undangan khusus untuk menjaga keamanan data pengunjung.
            </p>
            <div class="mt-8 p-4 rounded-2xl border" style="background:rgba(255,255,255,.05);border-color:rgba(255,255,255,.1)">
                <div class="flex items-center gap-2 text-sm font-semibold mb-2" style="color:var(--accent)">
                    <i data-lucide="key" class="w-4 h-4"></i> Kode Undangan
                </div>
                <p class="text-xs leading-relaxed" style="color:#a89080">
                    Hubungi administrator sistem untuk mendapatkan kode undangan sesuai role Anda.
                </p>
            </div>
        </div>
        <div class="text-xs" style="color:#5a4030">© <?= date('Y') ?> <?= e($restaurantName) ?></div>
    </div>

    <!-- Right: Form -->
    <div class="flex-1 flex items-center justify-center p-6 lg:p-10 overflow-y-auto">
        <div class="w-full max-w-md py-4">

            <!-- Mobile brand -->
            <div class="lg:hidden text-center mb-8">
                <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl text-2xl mb-3"
                     style="background:linear-gradient(135deg,var(--accent),var(--primary))">🍗</div>
                <h1 class="font-heading font-black text-2xl" style="color:var(--text)"><?= e($restaurantName) ?></h1>
            </div>

            <?php if ($success): ?>
            <!-- Sukses -->
            <div class="rounded-3xl p-8 text-center shadow-xl border" style="background:var(--surface);border-color:var(--border)">
                <div class="inline-flex items-center justify-center w-20 h-20 rounded-full mb-4"
                     style="background:#DCFCE7">
                    <i data-lucide="check-circle-2" class="w-10 h-10 text-green-600"></i>
                </div>
                <h2 class="font-heading font-bold text-xl mb-2" style="color:var(--text)">Akun Berhasil Dibuat!</h2>
                <p class="text-sm mb-6" style="color:var(--text-muted)">
                    Akun Anda telah terdaftar. Silakan login menggunakan kredensial yang baru dibuat.
                </p>
                <a href="login.php" class="inline-flex items-center gap-2 px-6 py-3 rounded-2xl text-white font-semibold text-sm"
                   style="background:var(--primary)">
                    <i data-lucide="log-in" class="w-4 h-4"></i>
                    Pergi ke Halaman Login
                </a>
            </div>

            <?php else: ?>
            <!-- Error global -->
            <?php if (!empty($errors['_global'])): ?>
            <div class="flex items-center gap-3 p-3.5 rounded-2xl mb-4 text-sm bg-red-50 border border-red-200 text-red-700">
                <i data-lucide="x-circle" class="w-4 h-4 shrink-0"></i>
                <span><?= e($errors['_global']) ?></span>
            </div>
            <?php endif; ?>

            <div class="rounded-3xl p-7 shadow-xl border" style="background:var(--surface);border-color:var(--border)">
                <h2 class="font-heading font-bold text-xl mb-1" style="color:var(--text)">Daftar Akun Baru</h2>
                <p class="text-xs mb-6" style="color:var(--text-muted)">Semua kolom wajib diisi. Gunakan kode undangan yang valid.</p>

                <form method="POST" class="space-y-4" novalidate>
                    <?= csrf_field() ?>

                    <!-- Role -->
                    <div>
                        <label class="block text-xs font-semibold mb-2" style="color:var(--text)">Daftar sebagai</label>
                        <div class="grid grid-cols-3 gap-2.5">
                            <label class="role-card flex flex-col items-center gap-1.5 p-3 rounded-2xl border-2 cursor-pointer"
                                   style="border-color:var(--border)">
                                <input type="radio" name="role" value="owner" class="sr-only"
                                       <?= $fields['role'] === 'owner' ? 'checked' : '' ?>>
                                <div class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0"
                                     style="background:var(--primary-soft)">
                                    <i data-lucide="store" class="w-4 h-4" style="color:var(--primary)"></i>
                                </div>
                                <div class="text-center">
                                    <div class="font-heading font-bold text-xs" style="color:var(--text)">Owner</div>
                                    <div class="text-[10px]" style="color:var(--text-muted)">Pemilik</div>
                                </div>
                            </label>
                            <label class="role-card flex flex-col items-center gap-1.5 p-3 rounded-2xl border-2 cursor-pointer"
                                   style="border-color:var(--border)">
                                <input type="radio" name="role" value="kasir" class="sr-only"
                                       <?= $fields['role'] === 'kasir' ? 'checked' : '' ?>>
                                <div class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0"
                                     style="background:var(--primary-soft)">
                                    <i data-lucide="receipt" class="w-4 h-4" style="color:var(--primary)"></i>
                                </div>
                                <div class="text-center">
                                    <div class="font-heading font-bold text-xs" style="color:var(--text)">Admin</div>
                                    <div class="text-[10px]" style="color:var(--text-muted)">Kasir</div>
                                </div>
                            </label>
                            <label class="role-card flex flex-col items-center gap-1.5 p-3 rounded-2xl border-2 cursor-pointer"
                                   style="border-color:var(--border)">
                                <input type="radio" name="role" value="developer" class="sr-only"
                                       <?= $fields['role'] === 'developer' ? 'checked' : '' ?>>
                                <div class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 bg-indigo-100">
                                    <i data-lucide="monitor" class="w-4 h-4 text-indigo-600"></i>
                                </div>
                                <div class="text-center">
                                    <div class="font-heading font-bold text-xs" style="color:var(--text)">Tim IT</div>
                                    <div class="text-[10px]" style="color:var(--text-muted)">Teknis</div>
                                </div>
                            </label>
                        </div>
                        <?php if (!empty($errors['role'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['role']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Nama Lengkap -->
                    <div>
                        <label for="nama_lengkap" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">Nama Lengkap</label>
                        <input type="text" id="nama_lengkap" name="nama_lengkap" autocomplete="name"
                               value="<?= e($fields['nama_lengkap']) ?>"
                               class="input-field w-full px-4 py-2.5 rounded-xl border text-sm <?= !empty($errors['nama_lengkap']) ? 'input-err' : '' ?>"
                               placeholder="Nama sesuai KTP">
                        <?php if (!empty($errors['nama_lengkap'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['nama_lengkap']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Email -->
                    <div>
                        <label for="email" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">Email</label>
                        <input type="email" id="email" name="email" autocomplete="email"
                               value="<?= e($fields['email']) ?>"
                               class="input-field w-full px-4 py-2.5 rounded-xl border text-sm <?= !empty($errors['email']) ? 'input-err' : '' ?>"
                               placeholder="email@domain.com">
                        <?php if (!empty($errors['email'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['email']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Username -->
                    <div>
                        <label for="username" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">Username</label>
                        <input type="text" id="username" name="username" autocomplete="username"
                               value="<?= e($fields['username']) ?>"
                               class="input-field w-full px-4 py-2.5 rounded-xl border text-sm <?= !empty($errors['username']) ? 'input-err' : '' ?>"
                               placeholder="huruf_angka_underscore">
                        <?php if (!empty($errors['username'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['username']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Kode Undangan -->
                    <div>
                        <label for="invite_code" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">
                            Kode Undangan <span style="color:var(--primary)">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3.5" style="color:var(--text-muted)">
                                <i data-lucide="key" class="w-4 h-4"></i>
                            </span>
                            <input type="password" id="invite_code" name="invite_code"
                                   class="input-field w-full pl-10 pr-4 py-2.5 rounded-xl border text-sm <?= !empty($errors['invite_code']) ? 'input-err' : '' ?>"
                                   placeholder="Kode dari administrator">
                        </div>
                        <?php if (!empty($errors['invite_code'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['invite_code']) ?></p>
                        <?php else: ?>
                        <p class="text-xs mt-1" style="color:var(--text-muted)">Kode berbeda untuk setiap role.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="reg_password" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">Password</label>
                        <div class="relative">
                            <input type="password" id="reg_password" name="password" autocomplete="new-password"
                                   class="input-field w-full pr-11 px-4 py-2.5 rounded-xl border text-sm <?= !empty($errors['password']) ? 'input-err' : '' ?>"
                                   placeholder="Min. 8 karakter, huruf + angka"
                                   oninput="updateStrength(this.value)">
                            <button type="button" onclick="toggleRegPass()"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3.5" style="color:var(--text-muted)">
                                <i data-lucide="eye" class="w-4 h-4" id="regEyeIcon"></i>
                            </button>
                        </div>
                        <!-- Strength bar -->
                        <div class="mt-2 h-1 rounded-full overflow-hidden" style="background:#F0E2D2">
                            <div id="strengthBar" class="strength-bar" style="width:0%;background:#E8590C"></div>
                        </div>
                        <p id="strengthText" class="text-[10px] mt-1" style="color:var(--text-muted)">Masukkan password</p>
                        <?php if (!empty($errors['password'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['password']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Konfirmasi Password -->
                    <div>
                        <label for="password_confirm" class="block text-xs font-semibold mb-1.5" style="color:var(--text)">Konfirmasi Password</label>
                        <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password"
                               class="input-field w-full px-4 py-2.5 rounded-xl border text-sm <?= !empty($errors['password_confirm']) ? 'input-err' : '' ?>"
                               placeholder="Ulangi password">
                        <?php if (!empty($errors['password_confirm'])): ?>
                        <p class="text-xs mt-1 text-red-600"><?= e($errors['password_confirm']) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Submit -->
                    <button type="submit" id="regSubmitBtn"
                            class="w-full py-3 rounded-2xl text-white font-heading font-semibold text-sm flex items-center justify-center gap-2 transition-all"
                            style="background:var(--primary)">
                        <i data-lucide="user-plus" class="w-4 h-4"></i>
                        Daftar Sekarang
                    </button>

                    <p class="text-center text-xs" style="color:var(--text-muted)">
                        Sudah punya akun?
                        <a href="login.php" class="font-semibold" style="color:var(--primary)">Login di sini</a>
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
        { w: '0%',   bg: '#E8590C', text: 'Masukkan password' },
        { w: '25%',  bg: '#E03131', text: 'Lemah' },
        { w: '50%',  bg: '#F59F00', text: 'Sedang' },
        { w: '75%',  bg: '#2F9E44', text: 'Kuat' },
        { w: '100%', bg: '#1C7ED6', text: 'Sangat Kuat' },
    ];
    const lvl = val.length === 0 ? levels[0] : levels[Math.min(score, 4)];
    bar.style.width = lvl.w;
    bar.style.background = lvl.bg;
    txt.textContent = lvl.text;
    txt.style.color = lvl.bg;
}

// Role change → submit button color
document.querySelectorAll('input[name="role"]').forEach(r => {
    r.addEventListener('change', function() {
        const btn = document.getElementById('regSubmitBtn');
        btn.style.background = this.value === 'developer' ? '#4263EB' : 'var(--primary)';
    });
});
document.querySelector('input[name="role"]:checked')?.dispatchEvent(new Event('change'));
</script>
</body>
</html>
