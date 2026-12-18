<?php
/**
 * includes/auth_layout.php — satu kerangka untuk login.php dan register.php.
 *
 * Halaman pemanggil hanya mengisi slot:
 *   $authTitle    judul <title>
 *   $authHeadline satu kalimat display di panel brand kanan
 *   $authAlerts   daftar ['type' => 'error'|'info', 'text' => '…']
 *   $authBody     HTML form (sudah dirender pemanggil)
 *   $authSwitch   baris tautan pindah login <-> daftar
 *   $authName / $authLogo   identitas restoran
 *
 * Yang TIDAK dilakukan di sini: validasi, CSRF, query, redirect — semua milik halaman.
 */
defined('KONTIVA_APP') or die('Akses langsung tidak diizinkan.');

$authTitle    = $authTitle    ?? 'KONTIVA';
$authHeadline = $authHeadline ?? 'Berapa orang yang lewat pintu hari ini?';
$authAlerts   = $authAlerts   ?? [];
$authBody     = $authBody     ?? '';
$authSwitch   = $authSwitch   ?? '';
$authName     = $authName     ?? 'Ayam Bang Jungko';
$authLogo     = $authLogo     ?? '';
$authLogoOk   = !empty($authLogo) && file_exists(__DIR__ . '/../' . $authLogo);
$authScript   = $authScript   ?? '';
?><!DOCTYPE html>
<html lang="id">
<head>
    <?php include __DIR__ . '/theme_boot.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/icons/favicon-32.png">
    <link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="KONTIVA">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="theme-color" content="#C2410C">
    <title><?= e($authTitle) ?> — KONTIVA | <?= e($authName) ?></title>
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/kontiva.css">
    <script src="https://unpkg.com/lucide@latest"></script>
</head>
<body class="auth">

    <!-- Panel brand: identitas produk. Di mobile jadi banner 140px di atas form. -->
    <aside class="auth__brand" aria-label="<?= e($authName) ?>">
        <?php $clClass = 'auth__art'; include __DIR__ . '/art_counting_line.php'; ?>
        <h2 class="auth__headline"><?= e($authHeadline) ?></h2>
    </aside>

    <!-- Tombol tema: pojok kanan atas halaman, semua lebar layar -->
    <button type="button" id="kThemeToggle" class="auth__theme"
            aria-label="Ganti tema terang atau gelap" aria-pressed="false"
            title="Ganti tema terang atau gelap">
        <i data-lucide="sun" class="k-theme-light" aria-hidden="true"></i>
        <i data-lucide="moon" class="k-theme-dark" aria-hidden="true"></i>
    </button>

    <main class="auth__form">
        <div class="auth__topbar">
            <div class="auth__brandmark">
                <?php if ($authLogoOk): ?>
                    <img src="<?= e($authLogo) ?>" alt="">
                <?php endif; ?>
                <span><?= e($authName) ?> · KONTIVA</span>
            </div>
        </div>

        <div class="auth__body">
            <div class="auth__inner">
                <?php foreach ($authAlerts as $alert): ?>
                    <div class="auth__alert auth__alert--<?= $alert['type'] === 'error' ? 'error' : 'info' ?>" role="alert">
                        <?= e($alert['text']) ?>
                    </div>
                <?php endforeach; ?>

                <?= $authBody ?>
                <?= $authSwitch ?>
            </div>
        </div>

        <div class="auth__foot">
            <span class="auth__note">Hanya data hitungan, tanpa rekaman wajah (UU PDP No. 27/2022).</span>
            <span class="auth__note">© <?= date('Y') ?> <?= e($authName) ?></span>
        </div>
    </main>

<script>
// Tema terang/gelap — mekanisme sama dengan topbar aplikasi (localStorage kontiva-theme)
(function () {
    var root = document.documentElement, btn = document.getElementById('kThemeToggle');
    var apply = function (t, persist) {
        root.dataset.theme = t;
        if (persist) { try { localStorage.setItem('kontiva-theme', t); } catch (e) {} }
        if (btn) btn.setAttribute('aria-pressed', String(t === 'dark'));
        window.dispatchEvent(new CustomEvent('kontiva:themechange', { detail: { theme: t } }));
    };
    if (btn) btn.addEventListener('click', function () {
        apply(root.dataset.theme === 'dark' ? 'light' : 'dark', true);
    });
    apply(root.dataset.theme === 'dark' ? 'dark' : 'light', false);
})();

// Tampilkan/sembunyikan password: satu pola untuk semua kolom
document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var inp = document.getElementById(btn.getAttribute('data-pw-toggle'));
        if (!inp) return;
        var show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        btn.textContent = show ? 'Sembunyikan' : 'Tampilkan';
        btn.setAttribute('aria-pressed', String(show));
    });
});

// Keadaan memproses: tombol mati + teks berubah, tanpa spinner berputar
document.querySelectorAll('form[data-busy]').forEach(function (form) {
    form.addEventListener('submit', function () {
        var btn = form.querySelector('[type="submit"]');
        if (!btn) return;
        btn.disabled = true;
        btn.classList.add('k-btn--busy');
        btn.textContent = btn.getAttribute('data-busy-label') || 'Memproses…';
    });
});

if (typeof lucide !== 'undefined') lucide.createIcons();
</script>
<?php if ($authScript !== ''): ?><script><?= $authScript ?></script><?php endif; ?>
</body>
</html>
