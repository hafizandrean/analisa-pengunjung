<?php
/**
 * API Koneksi Kamera Restoran (khusus Tim IT)
 * GET  : status koneksi, alamat restoran, kandidat IP, status tiap kamera
 * POST : {action: test|set_host|set_auto|use_my_ip|refresh}
 */

define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['developer']);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function rl_mask_uri(string $uri): string {
    return (string)preg_replace('#(://[^:/@]*:)[^/]*@#', '$1***@', $uri);
}

function rl_payload(PDO $pdo): array {
    $cams = [];
    foreach ($pdo->query("SELECT id, name, source_uri, is_active FROM cameras ORDER BY created_at ASC")->fetchAll() as $c) {
        $uri = (string)$c['source_uri'];
        $w = fetchLiveWorkerStatus(getCameraVisionUrl((string)$c['id']), 700);
        $cams[] = [
            'id'           => $c['id'],
            'name'         => $c['name'],
            'is_active'    => (int)$c['is_active'],
            'uri'          => rl_mask_uri($uri),
            'uses_resto'   => resto_uri_uses_token($uri),
            'resolved_uri' => tapo_uri_is_cloud($uri) ? 'Cloud Tapo (relay TP-Link)' : rl_mask_uri(resto_resolve_uri($uri)),
            'via_tapo'     => tapo_uri_is_cloud($uri),
            'port'         => resto_uri_port($uri),
            'worker'       => [
                'reachable'  => $w['reachable'],
                'running'    => $w['running'],
                'fps'        => $w['fps'],
                'connecting' => !empty($w['stats']['connecting']),
                'last_error' => $w['stats']['last_error'] ?? null,
            ],
        ];
    }
    $cands = [];
    foreach (resto_candidates() as $ip => $ts) {
        $cands[] = ['ip' => $ip, 'seen' => $ts];
    }
    $myIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return [
        'success'    => true,
        'host'       => resto_current_host(),
        'mode'       => resto_host_mode(),
        'status'     => resto_status(),
        'candidates' => $cands,
        'my_ip'      => resto_is_public_ipv4($myIp) ? $myIp : null,
        'cameras'    => $cams,
        'now'        => time(),
    ];
}

try {
    $pdo = getDBConnection();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        echo json_encode(rl_payload($pdo));
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        exit;
    }
    // Hanya JSON (form lintas-situs tidak bisa mengirim content-type ini tanpa preflight CORS)
    if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) {
        http_response_code(415);
        echo json_encode(['success' => false, 'message' => 'Content-Type harus application/json']);
        exit;
    }
    $input = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'JSON tidak valid']);
        exit;
    }
    $action = (string)($input['action'] ?? '');
    $user = $_SESSION['user']['username'] ?? 'tim-it';

    if ($action === 'test') {
        $host = strtolower(trim((string)($input['host'] ?? '')));
        $port = (int)($input['port'] ?? 0);
        if ($host === RESTO_HOST_TOKEN) $host = resto_current_host();
        if (!resto_valid_host($host)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Isi IP publik atau nama domain (DDNS) yang valid.']);
            exit;
        }
        echo json_encode(['success' => true, 'host' => $host, 'port' => $port] + resto_probe($host, $port));
        exit;
    }

    if ($action === 'set_host') {
        $host = strtolower(trim((string)($input['host'] ?? '')));
        if (!resto_valid_host($host)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Isi IP publik atau nama domain (DDNS) yang valid.']);
            exit;
        }
        saveSetting('resto_host', $host);
        saveSetting('resto_host_mode', 'manual');
        getAllSettings(true);
        resto_log($pdo, 'INFO', "Alamat restoran dikunci manual ke {$host} oleh {$user}.");
        echo json_encode(['message' => "Alamat restoran dikunci ke {$host}. Worker menyambung ulang dalam ±1 menit."] + rl_payload($pdo));
        exit;
    }

    if ($action === 'set_auto') {
        saveSetting('resto_host_mode', 'auto');
        getAllSettings(true);
        resto_log($pdo, 'INFO', "Alamat restoran kembali ke mode otomatis oleh {$user}.");
        echo json_encode(['message' => 'Mode otomatis aktif: IP restoran diikuti dari iPad kasir.'] + rl_payload($pdo));
        exit;
    }

    if ($action === 'use_my_ip') {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        if (!resto_is_public_ipv4($ip)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'IP Anda bukan IPv4 publik.']);
            exit;
        }
        saveSetting('resto_host', $ip);
        saveSetting('resto_host_mode', 'auto');
        getAllSettings(true);
        resto_log($pdo, 'INFO', "Alamat restoran diset ke {$ip} (IP perangkat {$user}).");
        echo json_encode(['message' => "Alamat restoran diset ke {$ip}."] + rl_payload($pdo));
        exit;
    }

    if ($action === 'refresh') {
        set_time_limit(60);
        resto_refresh($pdo);
        getAllSettings(true);
        echo json_encode(['message' => 'Pemeriksaan selesai.'] + rl_payload($pdo));
        exit;
    }

    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal']);
} catch (Throwable $e) {
    error_log('[KONTIVA] resto_link: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server.']);
}
