<?php
/**
 * config/settings.php — Settings Helper
 * Mendelegasikan ke config/database.php yang sudah berisi fungsi settings.
 * File ini dipertahankan untuk backward compatibility.
 */
defined('KONTIVA_APP') or define('KONTIVA_APP', true);

// Semua fungsi settings (getSetting, saveSetting, getAllSettings, initSettingsTable)
// kini ada di config/database.php — pastikan sudah di-require sebelum file ini.
if (!function_exists('getSetting')) {
    require_once __DIR__ . '/database.php';
}
