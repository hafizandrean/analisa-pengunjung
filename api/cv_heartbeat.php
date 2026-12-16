<?php
/**
 * api/cv_heartbeat.php — Endpoint heartbeat dari skrip Python CV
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
    $pdo    = getDBConnection();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $nowFn  = $driver === 'sqlite' ? "datetime('now','+7 hours')" : 'NOW()';

    $cameraId = trim((string)($data['id_kamera'] ?? $data['camera_id'] ?? ''));
    if ($cameraId === '') {
        $cameraId = resolveDefaultCameraId($pdo) ?? '';
    }
    if ($cameraId === '') {
        json_response(['ok' => false, 'error' => 'camera_id / id_kamera wajib diisi'], 422);
    }

    $stmt = $pdo->prepare(
        "INSERT INTO heartbeat_sistem
            (id_kamera, timestamp, status_stream, fps, latency_ms, cpu_percent, ram_percent, total_frame_diproses)
         VALUES (?, {$nowFn}, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([
        $cameraId,
        $data['status_stream']        ?? 'online',
        (float)($data['fps']           ?? 0),
        (float)($data['latency_ms']    ?? 0),
        (float)($data['cpu_percent']   ?? 0),
        (float)($data['ram_percent']   ?? 0),
        (int)  ($data['total_frame_diproses'] ?? 0),
    ]);

    // Hapus data heartbeat lebih dari 7 hari (cleanup otomatis)
    if ($driver === 'sqlite') {
        $pdo->exec("DELETE FROM heartbeat_sistem WHERE timestamp < datetime('now','-7 days','+7 hours')");
    } else {
        $pdo->exec("DELETE FROM heartbeat_sistem WHERE timestamp < DATE_SUB(NOW(), INTERVAL 7 DAY)");
    }

    json_response(['ok' => true, 'message' => 'Heartbeat tercatat']);
} catch (Exception $e) {
    error_log('[KONTIVA] cv_heartbeat error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Gagal menyimpan heartbeat'], 500);
}
