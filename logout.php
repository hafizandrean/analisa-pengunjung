<?php
/**
 * logout.php — Hancurkan sesi, hapus cookie, redirect ke login
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/includes/auth.php';

kontiva_session_start();

// Hancurkan session sepenuhnya
$_SESSION = [];

// Hapus session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy();

// Redirect ke login dengan pesan
header('Location: login.php?pesan=keluar');
exit;
