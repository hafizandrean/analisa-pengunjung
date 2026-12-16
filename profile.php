<?php
/**
 * profile.php — Dialihkan ke Pengaturan (bagian Profil Akun)
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_login();

header('Location: settings.php#profil-akun', true, 302);
exit;
