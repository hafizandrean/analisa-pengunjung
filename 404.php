<?php
/**
 * 404.php — Halaman tidak ditemukan.
 * Dipakai router.php untuk path yang tidak punya berkas tujuan.
 */
defined('KONTIVA_APP') or define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
if (session_status() === PHP_SESSION_NONE) session_start();
$user = $_SESSION['user'] ?? null;
http_response_code(404);
?><!DOCTYPE html>
<html lang="id">
<head>
    <?php include __DIR__ . '/includes/theme_boot.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Halaman tidak ditemukan — KONTIVA</title>
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/components.css">
    <link rel="stylesheet" href="/assets/css/kontiva.css">
</head>
<body class="err">
    <main class="err__inner">
        <div class="err__art">
            <?php $clClass = 'err__art-svg'; include __DIR__ . '/includes/art_counting_line.php'; ?>
        </div>

        <div class="err__code" data-figure>404</div>
        <h1 class="err__title">Halaman tidak ditemukan</h1>

        <p class="err__text">
            Alamat ini tidak ada di sistem. Mungkin tautannya salah atau halaman sudah dipindahkan.
        </p>

        <div class="err__actions">
            <a href="/<?= $user ? 'index.php' : 'login.php' ?>" class="k-btn k-btn--primary">
                <?= $user ? 'Kembali ke dashboard' : 'Masuk' ?>
            </a>
        </div>

        <p class="err__foot">KONTIVA · Ayam Bang Jungko</p>
    </main>
</body>
</html>
