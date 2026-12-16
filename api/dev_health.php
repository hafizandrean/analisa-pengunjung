<?php
/**
 * api/dev_health.php — Status kesehatan sistem untuk Developer
 * Auth: session + role developer
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
require_role('developer');

try {
    $pdo    = getDBConnection();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $dateExpr = $driver === 'sqlite' ? "strftime('%Y-%m-%d', timestamp)" : "DATE(timestamp)";
    $today = date('Y-m-d');

    // Status terkini per kamera (heartbeat terakhir)
    $camStatus = $pdo->query(
        "SELECT h.id_kamera, h.status_stream, h.fps, h.latency_ms,
                h.cpu_percent, h.ram_percent, h.total_frame_diproses, h.timestamp
         FROM heartbeat_sistem h
         INNER JOIN (
             SELECT id_kamera, MAX(timestamp) as latest
             FROM heartbeat_sistem
             GROUP BY id_kamera
         ) latest ON h.id_kamera = latest.id_kamera AND h.timestamp = latest.latest
         ORDER BY h.id_kamera ASC"
    )->fetchAll();

    // Riwayat 1 jam terakhir (60 data poin)
    if ($driver === 'sqlite') {
        $history = $pdo->query(
            "SELECT id_kamera, timestamp, status_stream, fps, latency_ms, cpu_percent, ram_percent
             FROM heartbeat_sistem
             WHERE timestamp >= datetime('now', '-1 hour', '+7 hours')
             ORDER BY timestamp DESC LIMIT 120"
        )->fetchAll();
    } else {
        $history = $pdo->query(
            "SELECT id_kamera, timestamp, status_stream, fps, latency_ms, cpu_percent, ram_percent
             FROM heartbeat_sistem
             WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
             ORDER BY timestamp DESC LIMIT 120"
        )->fetchAll();
    }

    // Total events hari ini
    $totalToday = (int)$pdo->query(
        "SELECT COUNT(*) FROM counting_events WHERE {$dateExpr} = '{$today}'"
    )->fetchColumn();

    // Ambang waktu "terlambat" (5 menit)
    $thresholdMinutes = 5;
    foreach ($camStatus as &$cam) {
        if (!empty($cam['timestamp'])) {
            $lastTs  = strtotime($cam['timestamp']);
            $diffMin = (time() - $lastTs) / 60;
            $cam['minutes_ago']   = round($diffMin, 1);
            $cam['is_late']       = $diffMin > $thresholdMinutes;
            $cam['status_label']  = $cam['status_stream'];
        } else {
            $cam['minutes_ago'] = null;
            $cam['is_late']     = true;
        }
    }
    unset($cam);

    json_response([
        'ok'          => true,
        'data' => [
            'cameras'      => $camStatus,
            'history'      => $history,
            'total_today'  => $totalToday,
            'server_time'  => date('Y-m-d H:i:s'),
            'threshold_min'=> $thresholdMinutes,
        ]
    ]);
} catch (Exception $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 500);
}
