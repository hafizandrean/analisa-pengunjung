<?php
/**
 * API Kamera Tapo lewat Cloud TP-Link — dipakai restoran (owner/kasir) & Tim IT.
 *
 * GET                       : status akun Tapo + daftar kamera (bila tertaut)
 * POST {action}             : login | mfa | resend | logout | connect
 *   login   {email, password}
 *   mfa     {code}
 *   resend  {method: app|email}
 *   connect {device_id, name?, location?, quality?: VGA|HD}
 *   logout  {}
 */

define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
$authUser = require_role(['owner', 'kasir', 'developer']);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function tc_out(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function tc_log(string $level, string $msg): void {
    try {
        getDBConnection()->prepare("INSERT INTO log_sistem (level, sumber, pesan) VALUES (?, 'cv', ?)")
            ->execute([$level, '[Tapo] ' . $msg]);
    } catch (Throwable $e) {
        error_log('[KONTIVA] tapo log: ' . $e->getMessage());
    }
}

/** Kamera Tapo yang sudah terhubung di KONTIVA: [device_id => camera_id]. */
function tc_connected(PDO $pdo): array {
    $map = [];
    foreach ($pdo->query("SELECT id, source_uri FROM cameras")->fetchAll() as $c) {
        $p = tapo_parse_uri((string)$c['source_uri']);
        if ($p) $map[$p['device_id']] = $c['id'];
    }
    return $map;
}

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'];
    $who = (string)($authUser['username'] ?? $authUser['full_name'] ?? 'pengguna');

    if ($method === 'GET') {
        session_write_close();
        $st = tapo_bridge_call('GET', '/status', null, 8);
        if ($st['http'] !== 200) {
            tc_out(200, ['success' => true, 'available' => false, 'linked' => false,
                         'message' => $st['data']['message'] ?? 'Layanan Tapo tidak tersedia.']);
        }
        $out = ['success' => true, 'available' => true] + $st['data'];
        unset($out['ok']);
        if (!empty($st['data']['linked'])) {
            $cams = tapo_bridge_call('GET', '/cameras', null, 25);
            if ($cams['http'] === 200) {
                $connected = tc_connected($pdo);
                $out['cameras'] = array_map(static function ($c) use ($connected) {
                    return [
                        'device_id' => (string)$c['device_id'],
                        'name'      => (string)$c['name'],
                        'model'     => (string)$c['model'],
                        'camera_id' => $connected[$c['device_id']] ?? null,
                    ];
                }, $cams['data']['cameras'] ?? []);
            } else {
                $out['cameras'] = [];
                $out['cameras_error'] = $cams['data']['message'] ?? 'Gagal memuat daftar kamera.';
                if (!empty($cams['data']['relogin'])) $out['relogin'] = true;
            }
        }
        tc_out(200, $out);
    }

    if ($method !== 'POST') {
        tc_out(405, ['success' => false, 'message' => 'Method not allowed']);
    }
    if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) {
        tc_out(415, ['success' => false, 'message' => 'Content-Type harus application/json']);
    }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) {
        tc_out(400, ['success' => false, 'message' => 'JSON tidak valid']);
    }
    $action = (string)($in['action'] ?? '');

    // Batasi percobaan login/kode per sesi (melindungi akun Tapo dari tebak-tebakan)
    if (in_array($action, ['login', 'mfa', 'resend'], true)) {
        $now = time();
        $hits = array_values(array_filter($_SESSION['_tapo_attempts'] ?? [], static fn($t) => $now - (int)$t < 600));
        if (count($hits) >= 10) {
            tc_out(429, ['success' => false, 'message' => 'Terlalu banyak percobaan. Tunggu 10 menit lalu coba lagi.']);
        }
        $hits[] = $now;
        $_SESSION['_tapo_attempts'] = $hits;
    }
    // Lepas kunci sesi: panggilan ke cloud TP-Link bisa memakan waktu & tidak boleh memblokir dashboard
    session_write_close();

    if ($action === 'login') {
        $email = trim((string)($in['email'] ?? ''));
        $password = (string)($in['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '' || strlen($password) > 200) {
            tc_out(422, ['success' => false, 'message' => 'Isi email & password akun Tapo dengan benar.']);
        }
        $r = tapo_bridge_call('POST', '/login', ['email' => $email, 'password' => $password], 40);
        if ($r['http'] !== 200) {
            tc_out($r['http'] === 400 ? 422 : 502, ['success' => false, 'message' => $r['data']['message'] ?? 'Login akun Tapo gagal.']);
        }
        if (($r['data']['status'] ?? '') === 'ok') tc_log('INFO', "Akun Tapo dihubungkan oleh {$who}.");
        tc_out(200, ['success' => true, 'status' => $r['data']['status'] ?? 'ok', 'sent_to' => $r['data']['sent_to'] ?? '']);
    }

    if ($action === 'mfa') {
        $code = preg_replace('/\D/', '', (string)($in['code'] ?? ''));
        if ($code === '' || strlen($code) > 10) {
            tc_out(422, ['success' => false, 'message' => 'Masukkan kode verifikasi (angka).']);
        }
        $r = tapo_bridge_call('POST', '/mfa', ['code' => $code], 40);
        if ($r['http'] !== 200) {
            tc_out($r['http'] === 400 ? 422 : 502, ['success' => false, 'message' => $r['data']['message'] ?? 'Verifikasi gagal.']);
        }
        tc_log('INFO', "Akun Tapo dihubungkan (verifikasi kode) oleh {$who}.");
        tc_out(200, ['success' => true, 'status' => 'ok']);
    }

    if ($action === 'resend') {
        $m = ($in['method'] ?? 'app') === 'email' ? 'email' : 'app';
        $r = tapo_bridge_call('POST', '/mfa/resend', ['method' => $m], 30);
        if ($r['http'] !== 200) {
            tc_out(422, ['success' => false, 'message' => $r['data']['message'] ?? 'Gagal mengirim ulang kode.']);
        }
        tc_out(200, ['success' => true, 'status' => 'mfa', 'sent_to' => $r['data']['sent_to'] ?? '']);
    }

    if ($action === 'logout') {
        tapo_bridge_call('POST', '/logout', [], 10);
        tc_log('WARNING', "Akun Tapo dilepas oleh {$who}. Kamera Tapo cloud berhenti sampai akun dihubungkan lagi.");
        tc_out(200, ['success' => true]);
    }

    if ($action === 'connect') {
        $deviceId = trim((string)($in['device_id'] ?? ''));
        if (!tapo_valid_device_id($deviceId)) {
            tc_out(422, ['success' => false, 'message' => 'Kamera tidak valid.']);
        }
        // Pastikan kamera memang ada di akun Tapo yang tertaut
        $cams = tapo_bridge_call('GET', '/cameras', null, 25);
        if ($cams['http'] !== 200) {
            tc_out(502, ['success' => false, 'message' => $cams['data']['message'] ?? 'Gagal memeriksa akun Tapo.']);
        }
        $found = null;
        foreach ($cams['data']['cameras'] ?? [] as $c) {
            if ((string)$c['device_id'] === $deviceId) { $found = $c; break; }
        }
        if (!$found) {
            tc_out(404, ['success' => false, 'message' => 'Kamera tidak ditemukan di akun Tapo ini.']);
        }
        $existing = tc_connected($pdo)[$deviceId] ?? null;
        if ($existing) {
            tc_out(200, ['success' => true, 'id' => $existing, 'already' => true, 'message' => 'Kamera ini sudah terhubung.']);
        }

        $name = trim((string)($in['name'] ?? '')) ?: (string)$found['name'];
        $name = mb_substr(preg_replace('/[\x00-\x1F<>]/u', '', $name) ?: 'Kamera Tapo', 0, 100);
        $location = trim((string)($in['location'] ?? '')) ?: 'Pintu Masuk';
        $location = mb_substr(preg_replace('/[\x00-\x1F<>]/u', '', $location) ?: 'Pintu Masuk', 0, 100);
        $quality = strtoupper((string)($in['quality'] ?? 'VGA')) === 'HD' ? 'HD' : 'VGA';

        $id = 'cam-' . bin2hex(random_bytes(6));
        $line = json_encode(['x1' => 100, 'y1' => 360, 'x2' => 1180, 'y2' => 360, 'direction_in' => 'down', 'offset' => 30]);
        [$w, $h] = $quality === 'HD' ? [1280, 720] : [640, 360];
        $pdo->prepare("INSERT INTO cameras (id, name, location, source_type, source_uri, resolution_width, resolution_height, fps, line_coords) VALUES (?, ?, ?, 'TAPO_CLOUD', ?, ?, ?, 15, ?)")
            ->execute([$id, $name, $location, tapo_build_uri($deviceId, $quality), $w, $h, $line]);
        tc_log('INFO', "Kamera Tapo \"{$name}\" ({$found['model']}) dihubungkan lewat cloud oleh {$who}.");
        tc_out(200, ['success' => true, 'id' => $id,
                     'message' => 'Kamera terhubung. Video & hitungan muncul dalam ±1 menit.']);
    }

    tc_out(422, ['success' => false, 'message' => 'Aksi tidak dikenal']);
} catch (Throwable $e) {
    error_log('[KONTIVA] tapo_cloud: ' . $e->getMessage());
    tc_out(500, ['success' => false, 'message' => 'Terjadi kesalahan server.']);
}
