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
    require_role(['owner', 'kasir', 'developer']);
}

$visionBaseUrl = getVisionBaseUrl();
$statusUrl = "{$visionBaseUrl}/status";
$feedUrl = "{$visionBaseUrl}/video_feed";

function callWorkerEndpoint(string $url, int $timeoutSeconds = 2): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeoutSeconds);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeoutSeconds);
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

function isLocalVisionUrl(string $url): bool {
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    return in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $status = checkStreamStatus($statusUrl);
    echo json_encode([
        'success' => true,
        'running' => $status['running'],
        'worker_online' => $status['worker_online'],
        'paused' => $status['paused'],
        'feed_url' => $feedUrl,
        'vision_base_url' => $visionBaseUrl,
        'stats' => $status['stats'],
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

    if ($action === 'status') {
        $status = checkStreamStatus($statusUrl);
        echo json_encode([
            'success' => true,
            'running' => $status['running'],
            'worker_online' => $status['worker_online'],
            'paused' => $status['paused'],
            'feed_url' => $feedUrl,
            'vision_base_url' => $visionBaseUrl,
            'stats' => $status['stats'],
        ]);
        exit;
    }

    if ($action === 'start') {
        $status = checkStreamStatus($statusUrl);
        $currentCam = $status['stats']['camera_id'] ?? null;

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

        // Jika worker online (misalnya sedang pause/standby), aktifkan kembali lewat HTTP endpoint
        if ($status['worker_online']) {
            callWorkerEndpoint("{$visionBaseUrl}/resume", 2);
            $newStatus = ['running' => false, 'worker_online' => true];
            for ($i = 0; $i < 4; $i++) {
                usleep(400000);
                $newStatus = checkStreamStatus($statusUrl);
                if ($newStatus['running']) break;
            }
            echo json_encode([
                'success' => true,
                'running' => $newStatus['running'],
                'worker_online' => $newStatus['worker_online'],
                'message' => $newStatus['running']
                    ? 'Kamera CCTV dan modul AI kembali aktif!'
                    : 'Perintah lanjutkan telah dikirim ke worker.',
                'feed_url' => $feedUrl,
            ]);
            exit;
        }

        // Mode dev lokal opsional (harus diaktifkan eksplisit dan bukan produksi)
        $allowLocalExec = !isProductionEnv()
            && getenv('VISION_ALLOW_LOCAL_EXEC') === '1'
            && isLocalVisionUrl($visionBaseUrl)
            && function_exists('popen');

        if ($allowLocalExec) {
            $rootDir = realpath(__DIR__ . '/..');
            $script = $rootDir . DIRECTORY_SEPARATOR . 'vision' . DIRECTORY_SEPARATOR . 'worker_php.py';
            $pyBin = trim((string)(getenv('PYTHON_BIN') ?: 'python'));
            $safeCam = escapeshellarg($cameraId);

            if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
                $cmd = "start /B \"\" " . escapeshellarg($pyBin) . " " . escapeshellarg($script) . " --camera-id={$safeCam}";
                @pclose(@popen($cmd, 'r'));
            } else {
                @exec(escapeshellarg($pyBin) . " " . escapeshellarg($script) . " --camera-id={$safeCam} > /dev/null 2>&1 &");
            }

            $newStatus = ['running' => false, 'worker_online' => false];
            for ($i = 0; $i < 6; $i++) {
                usleep(500000);
                $newStatus = checkStreamStatus($statusUrl);
                if ($newStatus['running']) break;
            }

            echo json_encode([
                'success' => $newStatus['running'],
                'running' => $newStatus['running'],
                'worker_online' => $newStatus['worker_online'],
                'message' => $newStatus['running']
                    ? 'Kamera CCTV dan modul AI berhasil dinyalakan!'
                    : 'Worker belum aktif, periksa log python lokal.',
                'feed_url' => $feedUrl,
            ]);
            exit;
        }

        echo json_encode([
            'success' => false,
            'running' => false,
            'worker_online' => false,
            'managed_externally' => true,
            'message' => 'Worker kamera tidak terhubung. Di produksi, jalankan worker otomatis lewat Windows Task Scheduler di PC kasir dan pastikan VISION_BASE_URL aktif.',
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

        // Notifikasi langsung ke worker Python lewat HTTP endpoint VISION_BASE_URL
        callWorkerEndpoint("{$visionBaseUrl}/set_store_status?status={$newStatus}", 2);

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
