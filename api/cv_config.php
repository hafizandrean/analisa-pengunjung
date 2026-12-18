<?php
/**
 * api/cv_config.php — Endpoint konfigurasi kamera & operasional untuk Python CV Worker
 * Auth: X-API-Key header (require_cv_api_key)
 * Method: GET (?camera_id=cam-1)
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

require_cv_api_key();

try {
    $pdo = getDBConnection();
    $cameraId = isset($_GET['camera_id']) ? trim((string)$_GET['camera_id']) : '';

    if ($cameraId !== '') {
        $stmt = $pdo->prepare(
            "SELECT * FROM cameras WHERE id = ? LIMIT 1"
        );
        $stmt->execute([$cameraId]);
        $cam = $stmt->fetch();
    } else {
        $stmt = $pdo->query(
            "SELECT * FROM cameras ORDER BY is_active DESC, created_at ASC LIMIT 1"
        );
        $cam = $stmt->fetch();
    }

    if (!$cam) {
        json_response(['ok' => false, 'error' => 'Kamera tidak ditemukan di database'], 404);
    }

    $defaultLine = [
        'x1' => 120,
        'y1' => 380,
        'x2' => 1160,
        'y2' => 380,
        'direction_in' => 'down',
        'offset' => 35,
    ];
    $decodedLine = json_decode($cam['line_coords'] ?? '', true);
    $lineCoords = is_array($decodedLine) ? array_merge($defaultLine, $decodedLine) : $defaultLine;

    $allSettings = getAllSettings();
    $workerSettings = [
        'timezone'             => $allSettings['timezone'] ?? 'Asia/Jakarta',
        'opening_time'         => $allSettings['opening_time'] ?? '10:00',
        'closing_time'         => $allSettings['closing_time'] ?? '22:00',
        'auto_operating_hours' => $allSettings['auto_operating_hours'] ?? '1',
        'store_status'         => $allSettings['store_status'] ?? 'closed',
    ];

    $today = date('Y-m-d');
    $countStmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN direction = 'IN' THEN count_value ELSE 0 END), 0) AS total_in,
            COALESCE(SUM(CASE WHEN direction = 'OUT' THEN count_value ELSE 0 END), 0) AS total_out
         FROM counting_events
         WHERE camera_id = ? AND DATE(event_timestamp) = ?"
    );
    $countStmt->execute([$cam['id'], $today]);
    $countRow = $countStmt->fetch() ?: ['total_in' => 0, 'total_out' => 0];

    $cameraPayload = [
        'id'                   => $cam['id'],
        'name'                 => $cam['name'],
        'location'             => $cam['location'],
        'source_type'          => $cam['source_type'],
        'source_uri'           => camera_resolve_source_uri((string)$cam['source_uri']),
        'resolution_width'     => (int)$cam['resolution_width'],
        'resolution_height'    => (int)$cam['resolution_height'],
        'fps'                  => (int)$cam['fps'],
        'line_coords'          => $lineCoords,
        'confidence_threshold' => isset($cam['confidence_threshold']) ? (float)$cam['confidence_threshold'] : 0.35,
        'is_active'            => (int)$cam['is_active'],
    ];

    json_response([
        'ok'           => true,
        'camera'       => $cameraPayload,
        'source_uri'   => camera_resolve_source_uri((string)$cam['source_uri']),
        'line_coords'  => $lineCoords,
        'settings'     => $workerSettings,
        'today_counts' => [
            'date'      => $today,
            'total_in'  => (int)$countRow['total_in'],
            'total_out' => (int)$countRow['total_out'],
        ],
    ]);
} catch (Exception $e) {
    error_log('[KONTIVA] cv_config error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Gagal membaca konfigurasi kamera'], 500);
}
