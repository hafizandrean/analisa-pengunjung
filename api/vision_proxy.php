<?php
/**
 * Proxy worker AI Vision → browser (khusus deployment server, VISION_PROXY=1).
 *
 * Worker Python berjalan di server (127.0.0.1:<port per kamera>) dan tidak terbuka
 * ke internet. Browser mengakses video & status lewat endpoint ini, yang WAJIB login:
 *   api/vision_proxy.php/<camera_id>/status
 *   api/vision_proxy.php/<camera_id>/video_feed
 */

define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

if (!visionProxyEnabled()) {
    http_response_code(404);
    exit;
}

require_login();
// Lepas kunci sesi: stream MJPEG berlangsung lama dan tidak boleh memblokir request lain
session_write_close();

$path = (string)($_SERVER['PATH_INFO'] ?? '');
if (!preg_match('#^/([A-Za-z0-9_\-]{1,50})/(status|video_feed)/?$#', $path, $m)) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Endpoint tidak dikenal']);
    exit;
}
[$_, $cameraId, $endpoint] = $m;

try {
    $stmt = getDBConnection()->prepare('SELECT 1 FROM cameras WHERE id = :id');
    $stmt->execute([':id' => $cameraId]);
    if (!$stmt->fetchColumn()) {
        http_response_code(404);
        exit;
    }
} catch (Throwable $e) {
    http_response_code(503);
    exit;
}

$target = getCameraVisionUrl($cameraId) . '/' . $endpoint;

if ($endpoint === 'status') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $ch = curl_init($target);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT_MS => 600,
        CURLOPT_TIMEOUT_MS => 1500,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code !== 200) {
        http_response_code(502);
        echo json_encode(['success' => false, 'worker_online' => false]);
        exit;
    }
    echo $body;
    exit;
}

// ---- video_feed: teruskan stream MJPEG apa adanya ----
set_time_limit(0);
ignore_user_abort(false);
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}
@ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) {
    ob_end_flush();
}

$headersSent = false;
$ch = curl_init($target);
curl_setopt_array($ch, [
    CURLOPT_CONNECTTIMEOUT_MS => 1500,
    CURLOPT_TIMEOUT => 0,
    CURLOPT_LOW_SPEED_LIMIT => 1,
    CURLOPT_LOW_SPEED_TIME => 20,
    CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headersSent): int {
        if (stripos($line, 'Content-Type:') === 0 && !$headersSent) {
            header(trim($line));
            header('Cache-Control: no-store');
            header('X-Accel-Buffering: no');
            $headersSent = true;
        }
        return strlen($line);
    },
    CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk): int {
        echo $chunk;
        flush();
        // Hentikan tarikan dari worker begitu penonton menutup halaman
        return connection_aborted() ? 0 : strlen($chunk);
    },
]);
$ok = curl_exec($ch);
curl_close($ch);
if ($ok === false && !$headersSent) {
    http_response_code(502);
}
