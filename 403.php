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
    <link rel="stylesheet" href="/assets/css/kontiva.css">
    <?php include __DIR__ . '/includes/theme_boot.php'; ?>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500&display=swap');
        body { font-family: 'Inter', system-ui, sans-serif; }
        h1,h2,h3 { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4" style="background:var(--k-bg)">
    <div class="max-w-md w-full text-center">
        <!-- Icon -->
        <div class="inline-flex items-center justify-center w-24 h-24 rounded-lg mb-6" style="background:var(--k-primary-soft)">
            <i data-lucide="shield-off" class="w-12 h-12" style="color:var(--k-primary-ink)"></i>
        </div>

        <!-- Error Code -->
        <div class="text-8xl font-semibold mb-2" style="color:var(--k-primary-ink);font-family:'Plus Jakarta Sans',sans-serif">403</div>
        <h1 class="text-2xl font-semibold mb-2" style="color:var(--k-text)">Akses Ditolak</h1>
        <p class="mb-8 text-sm leading-relaxed" style="color:var(--k-text-muted)">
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
                   class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-lg text-white font-semibold text-sm transition"
                   style="background:var(--k-primary)">
                    <i data-lucide="home" class="w-4 h-4"></i>
                    Kembali ke Dashboard
                </a>
            <?php endif; ?>
            <a href="login.php"
               class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-lg font-semibold text-sm transition-colors border"
               style="background:var(--k-surface);border-color:var(--k-border);color:var(--k-text-muted)">
                <i data-lucide="log-in" class="w-4 h-4"></i>
                <?= $user ? 'Ganti Akun' : 'Login' ?>
            </a>
        </div>

        <p class="mt-8 text-xs" style="color:var(--k-text-muted)">KONTIVA — Ayam Bang Jungko Visitor Analytics</p>
    </div>
    <script>lucide.createIcons();</script>
</body>
</html>
