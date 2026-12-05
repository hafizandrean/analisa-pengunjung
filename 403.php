<?php
/**
 * 403.php — Halaman Akses Ditolak (Forbidden)
 * Dipanggil oleh require_role() di includes/auth.php
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) session_start();
$user = $_SESSION['user'] ?? null;
$role = $user['role'] ?? 'guest';
$backUrl = ($role === 'developer') ? 'system.php' : 'index.php';
http_response_code(403);
?><!DOCTYPE html>
<html lang="id">
<head>
    <?php include __DIR__ . '/includes/theme_boot.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akses ditolak — KONTIVA</title>
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/kontiva.css">
</head>
<body class="err">
    <main class="err__inner">
        <div class="err__art">
            <?php $clClass = 'err__art-svg'; include __DIR__ . '/includes/art_counting_line.php'; ?>
        </div>

        <div class="err__code" data-figure>403</div>
        <h1 class="err__title">Akses ditolak</h1>

        <p class="err__text">
            Halaman ini bukan untuk peran Anda.
            <?php if ($user): ?>
                Akun <strong><?= htmlspecialchars($user['full_name'] ?: ($user['email'] ?? '')) ?></strong>
                masuk sebagai <strong><?= htmlspecialchars(['owner' => 'Owner', 'kasir' => 'Admin', 'developer' => 'Tim IT'][$role] ?? $role) ?></strong>.
            <?php else: ?>
                Silakan masuk terlebih dahulu.
            <?php endif; ?>
        </p>

        <div class="err__actions">
            <?php if ($user): ?>
                <a href="<?= $backUrl ?>" class="k-btn k-btn--primary">Kembali ke dashboard</a>
            <?php endif; ?>
            <a href="login.php" class="k-btn k-btn--secondary"><?= $user ? 'Ganti akun' : 'Masuk' ?></a>
        </div>

        <p class="err__foot">KONTIVA · Ayam Bang Jungko</p>
    </main>
</body>
</html>
