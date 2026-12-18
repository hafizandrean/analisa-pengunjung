<?php
/**
 * API Stream Control & Status
 * /api/stream_control.php
 * Mengontrol status worker Python AI Vision melalui endpoint HTTP worker (VISION_BASE_URL)
 * tanpa bergantung pada exec() atau path lokal di server hosting.
 */

define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// GET status: semua role yang login (dipakai dashboard realtime)
// POST start/stop/store status: Owner, Admin (kasir), & Tim IT (developer)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_login();
} else {
    $streamAuthUser = require_role(['owner', 'kasir', 'developer']);
}

// Multi-kamera: setiap kamera punya worker & port sendiri (lihat getCameraVisionUrl()).
// URL worker ditentukan per kamera di bawah, setelah camera_id diketahui.

function isLocalVisionUrl(string $url): bool {
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    return in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
}

function callWorkerEndpoint(string $url, int $timeoutSeconds = 2): array {
    $isLocal = isLocalVisionUrl($url);
    $connectTimeoutMs = $isLocal ? 250 : ($timeoutSeconds * 1000);
    $timeoutMs = $isLocal ? max(500, min(800, $timeoutSeconds * 1000)) : ($timeoutSeconds * 1000);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT_MS, $timeoutMs);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, $connectTimeoutMs);
    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = ($httpCode >= 200 && $httpCode < 300 && $response) ? json_decode($response, true) : null;
    return [
        'ok' => ($httpCode >= 200 && $httpCode < 300),
        'http_code' => $httpCode,
        'body' => $response,
        'json' => is_array($json) ? $json : null,
    ];
}

function checkStreamStatus(string $statusUrl): array {
    $res = callWorkerEndpoint($statusUrl, 2);
    if ($res['ok'] && is_array($res['json'])) {
        $json = $res['json'];
        return [
            'running' => !empty($json['is_active']),
            'worker_online' => !empty($json['worker_online']) || true,
            'paused' => !empty($json['paused']),
            'stats' => $json,
        ];
    }
    return [
        'running' => false,
        'worker_online' => false,
        'paused' => false,
        'stats' => null,
    ];
}

function canRunLocalWorker(string $visionBaseUrl): bool {
    return !isProductionEnv()
        && getenv('VISION_ALLOW_LOCAL_EXEC') !== '0'
        && isLocalVisionUrl($visionBaseUrl)
        && function_exists('popen');
}

function resolvePythonBinary(string $rootDir): string {
    $envBin = trim((string)(getenv('PYTHON_BIN') ?: ''));
    if ($envBin !== '') {
        return $envBin;
    }

    $isWin = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
    $candidates = $isWin
        ? [
            $rootDir . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe',
            $rootDir . DIRECTORY_SEPARATOR . 'venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe',
        ]
        : [
            $rootDir . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'python',
            $rootDir . DIRECTORY_SEPARATOR . 'venv' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'python',
        ];

    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }

    if ($isWin && function_exists('shell_exec')) {
        $whereOut = @shell_exec('where python 2>NUL');
        if ($whereOut) {
            foreach (preg_split('/\r\n|\r|\n/', trim($whereOut)) as $line) {
                $line = trim($line);
                if ($line !== '' && stripos($line, 'WindowsApps') === false && is_file($line)) {
                    return $line;
                }
            }
        }
        return 'python';
    }

    return 'python3';
}

function spawnLocalWorker(string $cameraId, string $visionBaseUrl): void {
    $rootDir = realpath(__DIR__ . '/..');
    $script = $rootDir . DIRECTORY_SEPARATOR . 'vision' . DIRECTORY_SEPARATOR . 'worker_php.py';
    $pyBin = resolvePythonBinary($rootDir);
    $logDir = $rootDir . DIRECTORY_SEPARATOR . 'vision' . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    // Log terpisah per kamera agar beberapa worker bisa berjalan bersamaan
    $safeId  = preg_replace('/[^A-Za-z0-9_\-]/', '_', $cameraId) ?: 'default';
    $logFile = $logDir . DIRECTORY_SEPARATOR . "worker_{$safeId}.log";
    $errFile = $logDir . DIRECTORY_SEPARATOR . "worker_{$safeId}.err.log";

    $port = (int)(parse_url($visionBaseUrl, PHP_URL_PORT) ?: 8080);
    $apiUrl = trim((string)(getenv('PHP_API_URL') ?: ''));
    if ($apiUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $apiUrl = "{$scheme}://{$_SERVER['HTTP_HOST']}/api/events.php";
    }

    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $psArgs = ['-u', $script, "--camera-id={$cameraId}", "--port={$port}"];
        if ($apiUrl !== '') {
            $psArgs[] = "--api={$apiUrl}";
        }
        $escapedArgs = implode(', ', array_map(static fn(string $a): string => "'" . str_replace("'", "''", $a) . "'", $psArgs));
        $psSingle = static fn(string $s): string => "'" . str_replace("'", "''", $s) . "'";
        $psScript = sprintf(
            'Start-Process -FilePath %s -ArgumentList @(%s) -WorkingDirectory %s -RedirectStandardOutput %s -RedirectStandardError %s -WindowStyle Hidden',
            $psSingle($pyBin),
            $escapedArgs,
            $psSingle($rootDir),
            $psSingle($logFile),
            $psSingle($errFile)
        );
        $utf16 = function_exists('mb_convert_encoding')
            ? mb_convert_encoding($psScript, 'UTF-16LE', 'UTF-8')
            : iconv('UTF-8', 'UTF-16LE', $psScript);
        if ($utf16 !== false) {
            $cmd = 'powershell -NoProfile -NonInteractive -EncodedCommand ' . base64_encode($utf16);
            @pclose(@popen($cmd, 'r'));
            return;
        }
        $args = ' --camera-id=' . escapeshellarg($cameraId) . ' --port=' . $port
            . ($apiUrl !== '' ? ' --api=' . escapeshellarg($apiUrl) : '');
        $cmd = 'start /B "" ' . escapeshellarg($pyBin) . ' -u ' . escapeshellarg($script) . $args;
        @pclose(@popen($cmd, 'r'));
    } else {
        $args = ' --camera-id=' . escapeshellarg($cameraId) . ' --port=' . $port
            . ($apiUrl !== '' ? ' --api=' . escapeshellarg($apiUrl) : '');
        $cmd = escapeshellarg($pyBin) . ' -u ' . escapeshellarg($script) . $args . ' > ' . escapeshellarg($logFile) . ' 2>&1 &';
        @exec($cmd);
    }
}

$method = $_SERVER['REQUEST_METHOD'];

function statusPayload(string $cameraId, array $status, string $visionBaseUrl): array {
    return [
        'success' => true,
        'camera_id' => $cameraId,
        'running' => $status['running'],
        'worker_online' => $status['worker_online'],
        'paused' => $status['paused'],
        'connecting' => !empty($status['stats']['connecting']),
        'last_error' => $status['stats']['last_error'] ?? null,
        'feed_url' => getCameraVisionPublicUrl($cameraId) . '/video_feed',
        'vision_base_url' => getCameraVisionPublicUrl($cameraId),
        'stats' => $status['stats'],
    ];
}

if ($method === 'GET') {
    $cameraId = trim((string)($_GET['camera_id'] ?? ''));
    if ($cameraId !== '' && $cameraId !== 'all') {
        $visionBaseUrl = getCameraVisionUrl($cameraId);
        $status = checkStreamStatus("{$visionBaseUrl}/status");
        echo json_encode(statusPayload($cameraId, $status, $visionBaseUrl));
        exit;
    }

    // Tanpa camera_id: ringkasan SEMUA kamera (dipakai dashboard "Semua Kamera")
    $all = fetchAllWorkersStatus(800);
    $cams = [];
    $primary = null;
    foreach ($all['workers'] as $camId => $w) {
        $cams[] = [
            'camera_id' => $camId,
            'running' => $w['running'],
            'worker_online' => $w['reachable'],
            'paused' => $w['paused'],
            'connecting' => !empty($w['stats']['connecting']),
            'feed_url' => getCameraVisionPublicUrl((string)$camId) . '/video_feed',
            'fps' => $w['fps'],
        ];
        if ($primary === null && $w['running']) $primary = $camId;
    }
    $primaryW = $primary !== null ? $all['workers'][$primary] : null;
    echo json_encode([
        'success' => true,
        'camera_id' => $primary,
        'running' => $all['running'],
        'worker_online' => $all['reachable'],
        'paused' => $all['paused'],
        'connecting' => (bool)array_filter($cams, static fn($c) => $c['connecting']),
        'last_error' => null,
        'feed_url' => $primaryW ? getCameraVisionPublicUrl((string)$primary) . '/video_feed' : (getVisionBaseUrl() . '/video_feed'),
        'vision_base_url' => $primaryW ? getCameraVisionPublicUrl((string)$primary) : getVisionBaseUrl(),
        'running_count' => $all['running_count'],
        'total' => $all['total'],
        'cameras' => $cams,
        'stats' => $primaryW['stats'] ?? null,
    ]);
    exit;
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $action = $input['action'] ?? 'status';
    $cameraId = trim((string)($input['camera_id'] ?? ''));
    if ($cameraId === '') {
        try {
            $cameraId = resolveDefaultCameraId(getDBConnection()) ?? '';
        } catch (Exception $e) {
            $cameraId = '';
        }
    }
    $visionBaseUrl = getCameraVisionUrl($cameraId);
    $statusUrl = "{$visionBaseUrl}/status";
    $feedUrl = getCameraVisionPublicUrl($cameraId) . '/video_feed';

    // Di server, worker berjalan otomatis 24 jam (systemd). Menyalakan/mematikan worker
    // hanya oleh Tim IT agar kamera tidak sengaja dimatikan dari iPad kasir.
    if (in_array($action, ['start', 'stop'], true) && visionProxyEnabled()
        && (($streamAuthUser['role'] ?? '') !== 'developer')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Kamera dikelola otomatis oleh Tim IT.']);
        exit;
    }

    if ($action === 'status') {
        echo json_encode(statusPayload($cameraId, checkStreamStatus($statusUrl), $visionBaseUrl));
        exit;
    }

    if ($action === 'start') {
        $status = checkStreamStatus($statusUrl);
        $currentCam = $status['stats']['camera_id'] ?? null;
        $allowLocalExec = canRunLocalWorker($visionBaseUrl);
        $workerInError = (($status['stats']['status'] ?? '') === 'error');

        if ($status['worker_online'] && $allowLocalExec && (($currentCam !== null && $currentCam !== '' && $currentCam !== $cameraId) || $workerInError)) {
            // Hentikan worker kamera sebelumnya / worker error agar diganti bersih ke kamera target
            callWorkerEndpoint("{$visionBaseUrl}/shutdown", 2);
            usleep(350000);
            $status = checkStreamStatus($statusUrl);
        }

        if ($status['running'] && ($currentCam === null || $currentCam === $cameraId)) {
            echo json_encode([
                'success' => true,
                'running' => true,
                'worker_online' => true,
                'message' => 'Kamera sudah aktif berjalan',
                'feed_url' => $feedUrl,
            ]);
            exit;
        }

        // Jika worker online (sedang pause atau sedang menghubungkan), aktifkan kembali lewat HTTP endpoint
        if ($status['worker_online'] && ($currentCam === null || $currentCam === $cameraId)) {
            if ($status['paused']) {
                callWorkerEndpoint("{$visionBaseUrl}/resume", 2);
            }
            echo json_encode([
                'success' => true,
                'starting' => true,
                'running' => false,
                'worker_online' => true,
                'message' => 'Menghubungkan live stream kamera...',
                'feed_url' => $feedUrl,
            ]);
            exit;
        }

        if ($allowLocalExec) {
            // Luncurkan worker secara non-blocking agar php -S tidak deadlock saat worker memanggil cv_config.php
            spawnLocalWorker($cameraId, $visionBaseUrl);

            echo json_encode([
                'success' => true,
                'starting' => true,
                'running' => false,
                'worker_online' => false,
                'message' => 'Menyalakan kamera & modul AI... Mohon tunggu beberapa detik.',
                'feed_url' => $feedUrl,
            ]);
            exit;
        }

        echo json_encode([
            'success' => false,
            'running' => false,
            'worker_online' => false,
            'managed_externally' => true,
            'message' => 'Worker kamera tidak terhubung. Sedang menyambung ke kamera restoran. Bila lebih dari 5 menit, hubungi Tim IT (menu Koneksi Kamera).',
            'feed_url' => $feedUrl,
        ]);
        exit;
    }

    if ($action === 'stop') {
        $res = callWorkerEndpoint("{$visionBaseUrl}/pause", 2);
        usleep(300000);
        $finalStatus = checkStreamStatus($statusUrl);

        if (!$res['ok'] && !$finalStatus['worker_online']) {
            echo json_encode([
                'success' => false,
                'running' => false,
                'worker_online' => false,
                'managed_externally' => true,
                'message' => 'Worker kamera sedang tidak terhubung.',
            ]);
            exit;
        }

        echo json_encode([
            'success' => !$finalStatus['running'],
            'running' => $finalStatus['running'],
            'worker_online' => $finalStatus['worker_online'],
            'message' => $finalStatus['running']
                ? 'Gagal menjeda kamera'
                : 'Kamera CCTV dijeda (standby)',
        ]);
        exit;
    }

    if ($action === 'toggle_store_status' || $action === 'set_store_status') {
        require_once __DIR__ . '/../config/settings.php';

        $currentStatus = getSetting('store_status', 'closed');
        if (isset($input['status'])) {
            $newStatus = ($input['status'] === 'open' || $input['status'] === '1') ? 'open' : 'closed';
        } else {
            $newStatus = ($currentStatus === 'open') ? 'closed' : 'open';
        }

        saveSetting('store_status', $newStatus);

        // Beri tahu SEMUA worker kamera yang sedang berjalan
        foreach (fetchAllWorkersStatus(600)['workers'] as $w) {
            if ($w['reachable']) {
                callWorkerEndpoint("{$w['url']}/set_store_status?status={$newStatus}", 1);
            }
        }

        $isOpen = ($newStatus === 'open');
        echo json_encode([
            'success' => true,
            'store_status' => $newStatus,
            'is_open' => $isOpen,
            'message' => $isOpen
                ? 'Restoran dibuka! Kamera mulai aktif menghitung pengunjung.'
                : 'Restoran ditutup. Kamera beralih ke mode standby (tidak menghitung).',
        ]);
        exit;
    }

    if ($action === 'reset_today_counters') {
        require_once __DIR__ . '/../config/database.php';
        require_once __DIR__ . '/../config/settings.php';

        $pdo = getDBConnection();
        $today = date('Y-m-d');

        $delStmt = $pdo->prepare("DELETE FROM counting_events WHERE camera_id = ? AND DATE(event_timestamp) = ?");
        $delStmt->execute([$cameraId, $today]);

        callWorkerEndpoint("{$visionBaseUrl}/reset", 2);

        echo json_encode([
            'success' => true,
            'message' => 'Hitungan pengunjung hari ini berhasil direset ke 0',
            'today' => $today,
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Aksi tidak dikenali']);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Metode tidak diizinkan']);
