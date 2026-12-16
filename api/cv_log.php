<?php
/**
 * api/cv_log.php — Endpoint log dari skrip Python CV
 * Auth: X-API-Key header
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_cv_api_key();

$data = json_decode(file_get_contents('php://input'), true) ?? [];

try {
    $pdo = getDBConnection();

    $validLevels  = ['INFO', 'WARNING', 'ERROR'];
    $validSumbers = ['cv', 'api', 'db', 'auth', 'system'];

    $level  = strtoupper($data['level'] ?? 'INFO');
    $sumber = strtolower($data['sumber'] ?? $data['source'] ?? 'cv');
    if (!in_array($level, $validLevels))   $level  = 'INFO';
    if (!in_array($sumber, $validSumbers)) $sumber = 'cv';

    $pesan = substr(trim($data['pesan'] ?? $data['message'] ?? ''), 0, 1000);
    if (empty($pesan)) json_response(['ok' => false, 'error' => 'Pesan tidak boleh kosong'], 400);

    $pdo->prepare("INSERT INTO log_sistem (level, sumber, pesan) VALUES (?, ?, ?)")
        ->execute([$level, $sumber, $pesan]);

    json_response(['ok' => true]);
} catch (Exception $e) {
    error_log('[KONTIVA] cv_log error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Gagal menyimpan log'], 500);
}
