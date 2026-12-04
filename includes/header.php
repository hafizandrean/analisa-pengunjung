<?php
/**
 * includes/header.php — Layout Partial Header & Sidebar
 * Role-aware: Owner (cokelat gelap) | Developer (navy gelap)
 * Menyertakan design tokens, bottom nav mobile, topbar.
 */
defined('KONTIVA_APP') or define('KONTIVA_APP', true);

// Auth & DB
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/lang.php';
require_once __DIR__ . '/../includes/auth.php';

kontiva_session_start();
$currentUser = $_SESSION['user'] ?? ['full_name' => 'Tamu', 'role' => 'owner', 'email' => ''];
$userRole    = $currentUser['role'] ?? 'owner';
$currentPage = basename($_SERVER['PHP_SELF']);

// Settings
$restaurantName    = getSetting('restaurant_name', 'Ayam Bang Jungko');
$restaurantTagline = getSetting('restaurant_tagline', 'KONTIVA Analytics');
$restaurantLogo    = getSetting('restaurant_logo', '');
$logoScale         = max(60, min(150, (int)getSetting('logo_scale', '100')));
$logoShape         = getSetting('logo_shape', 'rounded-xl');
$timezoneLabel     = getSetting('timezone_label', 'WIB (Asia/Jakarta)');

// Sidebar class sesuai role (kasir ikut palet owner — satu tema, bukan warna-warni)
$sidebarClass = $userRole === 'developer' ? 'k-sidebar--developer' : 'k-sidebar--owner';

// ---- Matriks akses per role ----
// owner     : semua data + monitoring realtime + export PDF
// kasir     : monitoring realtime + data pengunjung masuk/keluar (label UI: "Admin")
// developer : akses penuh (maintenance) — label UI: "Tim IT"
$navByRole = [
    'owner' => [
        ['href' => 'index.php',         'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
        ['href' => 'analytics.php',     'icon' => 'bar-chart-3',      'label' => 'Pola Keramaian'],
        ['href' => 'history.php',       'icon' => 'history',          'label' => 'Riwayat Pengunjung'],
        ['href' => 'api/export_pdf.php','icon' => 'file-down',        'label' => 'Unduh Laporan PDF'],
        ['href' => 'profile.php',       'icon' => 'user-circle',      'label' => 'Profil Akun'],
    ],
    'kasir' => [
        ['href' => 'index.php',   'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
        ['href' => 'history.php', 'icon' => 'history',          'label' => 'Pengunjung Masuk/Keluar'],
        ['href' => 'profile.php', 'icon' => 'user-circle',      'label' => 'Profil Akun'],
    ],
    'developer' => [
        ['group' => 'Data pengunjung'],
        ['href' => 'index.php',         'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
        ['href' => 'analytics.php',     'icon' => 'bar-chart-3',      'label' => 'Pola Keramaian'],
        ['href' => 'history.php',       'icon' => 'history',          'label' => 'Riwayat'],
        ['href' => 'api/export_pdf.php','icon' => 'file-down',        'label' => 'Unduh Laporan PDF'],
        ['group' => 'Sistem'],
        ['href' => 'system.php',   'icon' => 'activity',  'label' => 'Status Sistem'],
        ['href' => 'logs.php',     'icon' => 'file-text', 'label' => 'Log Sistem'],
        ['href' => 'cameras.php',  'icon' => 'camera',    'label' => 'Kamera & Garis'],
        ['href' => 'users.php',    'icon' => 'users',     'label' => 'Kelola Akun'],
        ['href' => 'settings.php', 'icon' => 'settings',  'label' => 'Pengaturan'],
    ],
];
$navItems = $navByRole[$userRole] ?? $navByRole['kasir'];

// Bottom nav (mobile) — 4 item utama per role
$bottomNavByRole = [
    'owner' => [
        ['href' => 'index.php',     'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
        ['href' => 'analytics.php', 'icon' => 'bar-chart-3',      'label' => 'Analitik'],
        ['href' => 'history.php',   'icon' => 'history',          'label' => 'Riwayat'],
        ['href' => 'profile.php',   'icon' => 'user-circle',      'label' => 'Profil'],
    ],
    'kasir' => [
        ['href' => 'index.php',   'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
        ['href' => 'history.php', 'icon' => 'history',          'label' => 'Riwayat'],
        ['href' => 'profile.php', 'icon' => 'user-circle',      'label' => 'Profil'],
    ],
    'developer' => [
        ['href' => 'index.php',  'icon' => 'layout-dashboard', 'label' => 'Dashboard'],
        ['href' => 'system.php', 'icon' => 'activity',         'label' => 'Sistem'],
        ['href' => 'logs.php',   'icon' => 'file-text',        'label' => 'Log'],
        ['href' => 'users.php',  'icon' => 'users',            'label' => 'Akun'],
    ],
];
$bottomNavItems = $bottomNavByRole[$userRole] ?? $bottomNavByRole['kasir'];

// Initials untuk avatar
$initials = strtoupper(substr($currentUser['full_name'] ?? 'U', 0, 1));
if (strpos($currentUser['full_name'] ?? '', ' ') !== false) {
    $parts = explode(' ', $currentUser['full_name']);
    $initials = strtoupper($parts[0][0] . ($parts[1][0] ?? ''));
}

// Waktu zone code
$tzCode = 'WIB';
if (str_contains($timezoneLabel, 'WITA')) $tzCode = 'WITA';
elseif (str_contains($timezoneLabel, 'WIT'))  $tzCode = 'WIT';
elseif (str_contains($timezoneLabel, 'UTC'))  $tzCode = 'UTC';
?><!DOCTYPE html>
<html lang="id">
<head>
    <?php include __DIR__ . '/theme_boot.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' — ' : '' ?>KONTIVA | <?= e($restaurantName) ?></title>

    <!-- Styles -->
    <link rel="stylesheet" href="/assets/css/kontiva.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>

    <?php if (isset($extraHead)) echo $extraHead; ?>
</head>
<body class="k-layout" style="background:var(--k-bg)">
    <script>
    // Terapkan status sidebar sebelum paint (anti-flash). Mobile selalu tertutup.
    try {
        if (window.innerWidth >= 1024 && localStorage.getItem('kSidebarCollapsed') === '1') {
            document.body.classList.add('k-rail');
        }
    } catch (e) {}
    </script>

    <div class="k-sidebar-backdrop" id="kSidebarBackdrop" aria-hidden="true"></div>

    <!-- ===== SIDEBAR ===== -->
    <aside class="k-sidebar <?= $sidebarClass ?>" id="kSidebar" role="navigation" aria-label="Navigasi utama">
        <!-- Brand -->
        <div class="k-sidebar__brand">
            <div class="k-sidebar__brand-main">
                <?php if (!empty($restaurantLogo) && file_exists(__DIR__ . '/../' . $restaurantLogo)): ?>
                    <div class="w-9 h-9 <?= $logoShape ?> overflow-hidden shrink-0 flex items-center justify-center bg-white/10">
                        <img src="<?= e($restaurantLogo) ?>" alt="Logo" class="w-full h-full object-contain p-1"
                             style="transform:scale(<?= $logoScale/100 ?>)">
                    </div>
                <?php else: ?>
                    <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 bg-white/10">
                        <i data-lucide="utensils-crossed" class="w-4 h-4" style="color:var(--k-accent)"></i>
                    </div>
                <?php endif; ?>
                <div class="k-brand-text overflow-hidden min-w-0">
                    <div class="text-sm font-heading font-semibold text-white leading-tight truncate"><?= e($restaurantName) ?></div>
                    <div class="text-[10px] font-medium truncate" style="color:var(--k-accent)">KONTIVA Analytics</div>
                </div>
            </div>
            <!-- Buka-tutup sidebar: kanan atas sidebar, bukan di navbar -->
            <button type="button" id="kSidebarToggle"
                    class="k-sidebar__toggle"
                    aria-controls="kSidebar"
                    aria-expanded="true"
                    aria-label="Perkecil menu">
                <i data-lucide="panel-left-close" class="w-4 h-4 k-tg-open" aria-hidden="true"></i>
                <i data-lucide="panel-left-open" class="w-4 h-4 k-tg-closed" aria-hidden="true"></i>
            </button>
        </div>

        <!-- Navigation: punya scroll sendiri, dikecualikan dari Lenis -->
        <nav class="k-sidebar__nav space-y-0.5" role="menubar" data-lenis-prevent>
            <?php foreach ($navItems as $item): ?>
                <?php if (isset($item['group'])): ?>
                    <div class="k-nav-label"><?= e($item['group']) ?></div>
                <?php else: ?>
                    <a href="<?= e($item['href']) ?>"
                       class="k-nav-item <?= $currentPage === $item['href'] ? 'active' : '' ?>"
                       role="menuitem"
                       <?= $currentPage === $item['href'] ? 'aria-current="page"' : '' ?>>
                        <i data-lucide="<?= $item['icon'] ?>" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>

        <!-- User card & logout -->
        <div class="k-sidebar__footer">
            <div class="flex items-center gap-2.5 p-2 rounded-xl"
                 style="background:rgba(255,255,255,.06)">
                <!-- Avatar initials -->
                <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-semibold shrink-0 text-white"
                     style="background:<?= $userRole === 'developer' ? 'rgba(66,99,235,.5)' : 'rgba(232,89,12,.5)' ?>">
                    <?= e($initials) ?>
                </div>
                <div class="k-user-meta overflow-hidden flex-1 min-w-0">
                    <div class="text-xs font-semibold text-white truncate"><?= e($currentUser['full_name'] ?? '') ?></div>
                    <div class="text-[10px] font-medium truncate"
                         style="color:<?= $userRole === 'developer' ? 'rgba(148,163,184,.7)' : 'rgba(212,184,154,.6)' ?>">
                        <?= e(role_label($userRole)) ?>
                    </div>
                </div>
                <a href="/logout.php" title="Keluar"
                   class="p-1.5 rounded-lg transition-colors shrink-0"
                   style="color:rgba(255,255,255,.4)"
                   onmouseover="this.style.color='#fff'" onmouseout="this.style.color='rgba(255,255,255,.4)'"
                   aria-label="Keluar dari sistem">
                    <i data-lucide="log-out" class="w-4 h-4" aria-hidden="true"></i>
                </a>
            </div>
        </div>
    </aside>

    <!-- ===== MAIN CONTENT ===== -->
    <div class="k-content">
        <!-- Topbar -->
        <header class="k-topbar" role="banner">
            <div class="flex items-center gap-3">
                <!-- Hamburger: hanya muncul saat sidebar jadi drawer (<1024px) -->
                <button type="button" id="kNavToggle"
                        class="k-topbar__menu p-2"
                        style="color:var(--k-text-muted);border-radius:var(--k-radius-sm)"
                        aria-label="Buka menu"
                        aria-controls="kSidebar"
                        aria-expanded="false">
                    <i data-lucide="menu" class="w-5 h-5" aria-hidden="true"></i>
                </button>

                <!-- Status & Clock -->
                <span class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold"
                      style="background:var(--k-success-soft);color:var(--k-success);border:1px solid color-mix(in srgb,var(--k-success) 30%,transparent)">
                    <span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span>
                    Sistem Aktif
                </span>
                <div class="flex items-center gap-1.5 text-xs font-mono font-semibold px-2.5 py-1.5 rounded-xl"
                     style="background:var(--k-bg);border:1px solid var(--k-border);color:var(--k-text)">
                    <i data-lucide="clock" class="w-3.5 h-3.5" style="color:var(--k-primary)"></i>
                    <span id="topbarClock"><?= date('H:i:s') ?></span>
                    <span class="text-[10px] font-sans font-semibold px-1.5 py-0.5 rounded-md"
                          style="background:var(--k-primary-soft);color:var(--k-primary)"><?= $tzCode ?></span>
                </div>
            </div>

            <div class="flex items-center gap-2.5">
                <!-- Tanggal -->
                <span class="hidden sm:flex items-center gap-1.5 text-xs font-semibold px-3 py-1.5 rounded-xl"
                      style="background:var(--k-bg);border:1px solid var(--k-border);color:var(--k-text-muted)">
                    <i data-lucide="calendar" class="w-3.5 h-3.5"></i>
                    <span><?= date('d M Y') ?></span>
                </span>

                <!-- Tema terang/gelap -->
                <button type="button" id="kThemeToggle"
                        class="p-2"
                        style="color:var(--k-text-muted);border-radius:var(--k-radius-sm);border:1px solid var(--k-border)"
                        aria-label="Ganti tema terang atau gelap"
                        aria-pressed="false">
                    <i data-lucide="sun" class="w-4 h-4 k-theme-light" aria-hidden="true"></i>
                    <i data-lucide="moon" class="w-4 h-4 k-theme-dark" aria-hidden="true"></i>
                </button>

                <!-- Role Badge -->
                <span class="k-role-badge k-role-badge--<?= $userRole ?>">
                    <?= e(role_label($userRole)) ?>
                </span>

                <!-- Avatar -->
                <div class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-semibold text-white"
                     style="background:var(--k-primary)">
                    <?= e($initials) ?>
                </div>
            </div>
        </header>

        <!-- Page Content -->
        <main class="k-page" role="main" id="kMain">
<?php // halaman di-output di bawah sini, ditutup oleh footer.php ?>
