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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 — Akses Ditolak | KONTIVA</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500&display=swap');
        body { font-family: 'Inter', system-ui, sans-serif; }
        h1,h2,h3 { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4" style="background:#FFF8F0">
    <div class="max-w-md w-full text-center">
        <!-- Icon -->
        <div class="inline-flex items-center justify-center w-24 h-24 rounded-2xl mb-6" style="background:#FFE8CC">
            <i data-lucide="shield-off" class="w-12 h-12" style="color:#E8590C"></i>
        </div>

        <!-- Error Code -->
        <div class="text-8xl font-semibold mb-2" style="color:#E8590C;font-family:'Plus Jakarta Sans',sans-serif">403</div>
        <h1 class="text-2xl font-semibold text-gray-900 mb-2">Akses Ditolak</h1>
        <p class="text-gray-500 mb-8 text-sm leading-relaxed">
            Anda tidak memiliki izin untuk mengakses halaman ini.<br>
            <?php if ($user): ?>
                Akun Anda (<strong><?= htmlspecialchars($user['full_name'] ?? $user['email'] ?? '') ?></strong>)
                memiliki role <strong><?= $role === 'owner' ? 'Owner' : 'Developer' ?></strong>
                yang tidak dapat membuka halaman ini.
            <?php else: ?>
                Silakan login terlebih dahulu.
            <?php endif; ?>
        </p>

        <div class="flex flex-col sm:flex-row gap-3 justify-center">
            <?php if ($user): ?>
                <a href="<?= $backUrl ?>"
                   class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-2xl text-white font-semibold text-sm transition"
                   style="background:#E8590C">
                    <i data-lucide="home" class="w-4 h-4"></i>
                    Kembali ke Dashboard
                </a>
            <?php endif; ?>
            <a href="login.php"
               class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-2xl font-semibold text-sm transition-colors border"
               style="background:#fff;border-color:#F0E2D2;color:#6B5E55">
                <i data-lucide="log-in" class="w-4 h-4"></i>
                <?= $user ? 'Ganti Akun' : 'Login' ?>
            </a>
        </div>

        <p class="mt-8 text-xs" style="color:#6B5E55">KONTIVA — Ayam Bang Jungko Visitor Analytics</p>
    </div>
    <script>lucide.createIcons();</script>
</body>
</html>
