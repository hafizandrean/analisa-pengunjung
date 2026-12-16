<?php
/**
 * includes/auth_check.php — Backward Compatibility Shim
 * Halaman yang meng-include file ini = area Tim IT (developer).
 */
defined('KONTIVA_APP') or define('KONTIVA_APP', true);
require_once __DIR__ . '/auth.php';
require_role('developer');
