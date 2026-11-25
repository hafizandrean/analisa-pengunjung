<?php
/**
 * includes/auth_check.php — Backward Compatibility Shim
 * Memanggil require_login() dari includes/auth.php
 */
defined('KONTIVA_APP') or define('KONTIVA_APP', true);
require_once __DIR__ . '/auth.php';
require_login();
