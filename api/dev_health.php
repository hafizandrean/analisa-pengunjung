<?php
/**
 * api/dev_health.php — Status kesehatan sistem secara real-time untuk Developer
 * Auth: session + role developer
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
$currentAuthUser = require_role(['owner', 'kasir', 'developer']);
$isDeveloper     = (($currentAuthUser['role'] ?? '') === 'developer');

try {
    $pdo    = getDBConnection();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $pdo->query('SELECT 1');

    $dateExpr = $driver === 'sqlite' ? "strftime('%Y-%m-%d', timestamp)" : "DATE(timestamp)";
    $evDateExpr = $driver === 'sqlite' ? "strftime('%Y-%m-%d', event_timestamp)" : "DATE(event_timestamp)";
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

    // Riwayat 1 jam terakhir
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

    $totalEvents  = (int)$pdo->query("SELECT COUNT(*) FROM counting_events")->fetchColumn();
    $totalToday   = (int)$pdo->query("SELECT COUNT(*) FROM counting_events WHERE {$evDateExpr} = '{$today}'")->fetchColumn();
    $totalCameras = (int)$pdo->query("SELECT COUNT(*) FROM cameras")->fetchColumn();
    $activeCams   = (int)$pdo->query("SELECT COUNT(*) FROM cameras WHERE is_active = 1")->fetchColumn();

    $thresholdMinutes = 5;
    $anyRecentHeartbeat = false;
    $latestHeartbeatFps = 0.0;

    foreach ($camStatus as &$cam) {
        if (!empty($cam['timestamp'])) {
            $lastTs  = strtotime($cam['timestamp']);
            $diffMin = (time() - $lastTs) / 60;
            $cam['minutes_ago']  = round($diffMin, 1);
            $cam['is_late']      = $diffMin > $thresholdMinutes;
            $cam['status_label'] = $cam['status_stream'];
            if (!$cam['is_late'] && $cam['status_stream'] === 'online') {
                $anyRecentHeartbeat = true;
                $latestHeartbeatFps = max($latestHeartbeatFps, (float)($cam['fps'] ?? 0.0));
            }
        } else {
            $cam['minutes_ago'] = null;
            $cam['is_late']     = true;
        }
    }
    unset($cam);

    $visionBaseUrl = getVisionBaseUrl();
    $liveWorker = fetchAllWorkersStatus(1500); // gabungan semua kamera

    // Gabungkan sinyal HTTP langsung dari worker & heartbeat DB
    $workerOnline = $liveWorker['running'] || $anyRecentHeartbeat;
    $workerState  = $liveWorker['reachable']
        ? $liveWorker['status']
        : ($anyRecentHeartbeat ? 'ONLINE' : 'OFFLINE');
    $workerFps    = $liveWorker['fps'] > 0 ? $liveWorker['fps'] : $latestHeartbeatFps;

    // Ambil log terbaru khusus untuk Tim IT (developer)
    $recentLogs = [];
    if ($isDeveloper) {
        try {
            $recentLogs = $pdo->query(
                "SELECT id, timestamp, level, sumber, pesan FROM log_sistem ORDER BY timestamp DESC LIMIT 15"
            )->fetchAll();
        } catch (Exception $e) {
            $recentLogs = [];
        }
        if (empty($recentLogs)) {
            try {
                $legacy = $pdo->query("SELECT id, created_at AS timestamp, level, source AS sumber, message AS pesan FROM system_logs ORDER BY created_at DESC LIMIT 15")->fetchAll();
                $recentLogs = $legacy;
            } catch (Exception $e) {}
        }
    }

    json_response([
        'ok' => true,
        'data' => [
            'web' => [
                'php_version' => PHP_VERSION,
                'app_env'     => isProductionEnv() ? 'production' : 'development',
                'sapi'        => PHP_SAPI,
                'healthy'     => true,
            ],
            'database' => [
                'connected' => true,
                'driver'    => $driver,
                'name'      => $driver === 'mysql' ? DB_NAME : basename(SQLITE_FILE),
                'host'      => $driver === 'mysql' ? DB_HOST . ':' . DB_PORT : 'local-file',
            ],
            'counts' => [
                'total_events'   => $totalEvents,
                'total_today'    => $totalToday,
                'total_cameras'  => $totalCameras,
                'active_cameras' => $activeCams,
            ],
            'worker' => [
                'vision_base_url'        => $visionBaseUrl,
                'reachable'              => $liveWorker['reachable'],
                'running'                => $workerOnline,
                'paused'                 => $liveWorker['paused'],
                'status'                 => $workerState,
                'fps'                    => round($workerFps, 1),
                'camera_id'              => $liveWorker['camera_id'],
                'running_count'          => $liveWorker['running_count'],
                'total_workers'          => $liveWorker['total'],
                'heartbeat_fresh'        => $anyRecentHeartbeat,
                'cv_api_key_configured'  => !empty(getenv('CV_API_KEY')),
                'default_camera_id'      => resolveDefaultCameraId($pdo),
            ],
            'cameras'       => $camStatus,
            'history'       => $history,
            'recent_logs'   => $recentLogs,
            'total_today'   => $totalToday,
            'server_time'   => date('Y-m-d H:i:s'),
            'threshold_min' => $thresholdMinutes,
        ],
    ]);
} catch (Exception $e) {
    json_response([
        'ok' => false,
        'error' => $e->getMessage(),
        'data' => [
            'web' => ['php_version' => PHP_VERSION, 'app_env' => isProductionEnv() ? 'production' : 'development', 'healthy' => true],
            'database' => ['connected' => false, 'driver' => DB_DRIVER, 'error' => $e->getMessage()],
        ],
    ], 500);
}
