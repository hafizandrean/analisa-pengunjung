<?php
/**
 * includes/resto_link.php — Koneksi server ↔ kamera di restoran (tanpa alat tambahan).
 *
 * Kamera dibuka ke internet lewat port forwarding router restoran. Alamat kamera di DB
 * memakai host khusus "resto", mis.  rtsp://user:pass@resto:35554/stream2
 * Host "resto" diganti otomatis dengan IP publik restoran yang:
 *   - dicatat dari iPad/HP kasir & owner saat membuka web (IP publik Wi-Fi restoran), lalu
 *   - DIVERIFIKASI: server hanya memakai IP yang benar-benar menjawab sebagai kamera RTSP.
 * Jadi IP restoran yang berubah-ubah (IP dinamis ISP) diikuti otomatis tanpa DDNS.
 * Tim IT juga bisa mengunci alamat manual (IP tetap / nama DDNS) di halaman Koneksi Kamera.
 */

if (!defined('KONTIVA_APP')) {
    http_response_code(403);
    exit;
}

const RESTO_HOST_TOKEN      = 'resto';
const RESTO_MAX_CANDIDATES  = 12;
const RESTO_CANDIDATE_TTL   = 14 * 86400;   // kandidat IP lebih tua dari 14 hari diabaikan
const RESTO_NOTE_INTERVAL   = 600;          // catat IP pengguna maksimal tiap 10 menit per sesi

/** Apakah URI kamera memakai host "resto"? */
function resto_uri_uses_token(string $uri): bool {
    $host = parse_url($uri, PHP_URL_HOST);
    return is_string($host) && strtolower($host) === RESTO_HOST_TOKEN;
}

/** Alamat restoran yang sedang dipakai (IP atau nama DDNS), '' bila belum diketahui. */
function resto_current_host(): string {
    return trim((string)(getAllSettings()['resto_host'] ?? ''));
}

/** 'auto' (ikuti IP pengguna yang terverifikasi) atau 'manual' (dikunci Tim IT). */
function resto_host_mode(): string {
    return (getAllSettings()['resto_host_mode'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
}

/** Ganti host "resto" pada URI kamera dengan alamat restoran saat ini. */
function resto_resolve_uri(string $uri): string {
    if (!resto_uri_uses_token($uri)) return $uri;
    $host = resto_current_host();
    if ($host === '') return $uri;
    $out = preg_replace('#^([a-z][a-z0-9+.\-]*://(?:[^/]*@)?)resto(?=[:/?]|$)#i', '${1}' . $host, $uri, 1);
    return is_string($out) ? $out : $uri;
}

/** Port tujuan pada URI (default RTSP 554). */
function resto_uri_port(string $uri): int {
    $port = (int)(parse_url($uri, PHP_URL_PORT) ?: 0);
    return ($port > 0 && $port <= 65535) ? $port : 554;
}

/** IPv4 publik yang valid (bukan privat / loopback / reserved)? */
function resto_is_public_ipv4(string $ip): bool {
    return (bool)filter_var($ip, FILTER_VALIDATE_IP,
        FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

/** Validasi host manual: IPv4 publik atau nama domain (DDNS). */
function resto_valid_host(string $host): bool {
    if ($host === '' || strlen($host) > 253) return false;
    if (filter_var($host, FILTER_VALIDATE_IP)) return resto_is_public_ipv4($host);
    return (bool)preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $host);
}

/**
 * Resolusi host → IPv4 publik (anti-SSRF: tolak alamat internal server).
 * @return string|null IP publik, atau null bila tidak valid / mengarah ke jaringan internal
 */
function resto_resolve_public_ip(string $host): ?string {
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return resto_is_public_ipv4($host) ? $host : null;
    }
    if (!resto_valid_host($host)) return null;
    $ip = gethostbyname($host);
    return ($ip !== $host && resto_is_public_ipv4($ip)) ? $ip : null;
}

/**
 * Uji apakah host:port menjawab sebagai kamera RTSP (perintah OPTIONS, tanpa login).
 * @return array{ok:bool, reason:string, message:string, ms:int}
 */
function resto_probe(string $host, int $port, float $timeout = 3.0): array {
    $t0 = microtime(true);
    $ms = static fn() => (int)round((microtime(true) - $t0) * 1000);
    $ip = resto_resolve_public_ip($host);
    if ($ip === null) {
        return ['ok' => false, 'reason' => 'invalid', 'message' => 'Alamat tidak valid atau bukan IP publik.', 'ms' => $ms()];
    }
    if ($port < 1 || $port > 65535) {
        return ['ok' => false, 'reason' => 'invalid', 'message' => 'Port tidak valid.', 'ms' => $ms()];
    }

    $errno = 0; $errstr = '';
    $fp = @stream_socket_client("tcp://{$ip}:{$port}", $errno, $errstr, $timeout);
    if (!$fp) {
        $refused = ($errno === 111 || $errno === 10061 || stripos($errstr, 'refused') !== false);
        return $refused
            ? ['ok' => false, 'reason' => 'refused', 'message' => 'Ditolak: port ' . $port . ' tertutup di router restoran (port forwarding belum diatur / salah port).', 'ms' => $ms()]
            : ['ok' => false, 'reason' => 'timeout', 'message' => 'Tidak ada jawaban: port forwarding belum aktif, router memblokir, atau internet restoran memakai CGNAT (tanpa IP publik).', 'ms' => $ms()];
    }
    stream_set_timeout($fp, (int)ceil($timeout));
    @fwrite($fp, "OPTIONS rtsp://{$ip}:{$port}/ RTSP/1.0\r\nCSeq: 1\r\nUser-Agent: KONTIVA-Probe\r\n\r\n");
    $line = (string)@fgets($fp, 256);
    @fclose($fp);

    if (strncmp($line, 'RTSP/1.0', 8) === 0) {
        return ['ok' => true, 'reason' => 'ok', 'message' => 'Kamera menjawab (' . trim($line) . ').', 'ms' => $ms()];
    }
    return ['ok' => false, 'reason' => 'not_rtsp', 'message' => 'Port terbuka tetapi bukan kamera RTSP (cek tujuan port forwarding).', 'ms' => $ms()];
}

/** Daftar kandidat IP restoran: [ip => last_seen_unix], terbaru dulu. */
function resto_candidates(): array {
    $raw = json_decode((string)(getAllSettings()['resto_ip_candidates'] ?? '[]'), true);
    if (!is_array($raw)) return [];
    $out = [];
    foreach ($raw as $ip => $ts) {
        if (is_string($ip) && resto_is_public_ipv4($ip) && is_numeric($ts)) {
            $out[$ip] = (int)$ts;
        }
    }
    arsort($out);
    return $out;
}

/**
 * Catat IP publik pengguna yang sedang login (dipanggil dari require_login).
 * Hanya aktif di server (VISION_PROXY=1). Ringan: maksimal 1 tulis per 10 menit per sesi.
 */
function resto_note_client_ip(): void {
    if (!function_exists('visionProxyEnabled') || !visionProxyEnabled()) return;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (!resto_is_public_ipv4($ip)) return;
    $noted = $_SESSION['_resto_ip_noted'] ?? [];
    if (isset($noted[$ip]) && time() - (int)$noted[$ip] < RESTO_NOTE_INTERVAL) return;

    try {
        $cands = resto_candidates();
        $cands[$ip] = time();
        arsort($cands);
        $cands = array_slice($cands, 0, RESTO_MAX_CANDIDATES, true);
        saveSetting('resto_ip_candidates', json_encode($cands));
        $_SESSION['_resto_ip_noted'] = [$ip => time()];
    } catch (Throwable $e) {
        error_log('[KONTIVA] resto_note_client_ip: ' . $e->getMessage());
    }
}

/** Kamera aktif yang memakai host "resto". */
function resto_cameras(PDO $pdo, bool $activeOnly = true): array {
    $sql = "SELECT id, name, source_uri, is_active FROM cameras" . ($activeOnly ? " WHERE is_active = 1" : "") . " ORDER BY created_at ASC";
    return array_values(array_filter(
        $pdo->query($sql)->fetchAll(),
        static fn($c) => resto_uri_uses_token((string)$c['source_uri'])
    ));
}

function resto_status(): array {
    $s = json_decode((string)(getAllSettings()['resto_link_status'] ?? ''), true);
    return is_array($s) ? $s : [];
}

function resto_log(PDO $pdo, string $level, string $msg): void {
    try {
        $pdo->prepare("INSERT INTO log_sistem (level, sumber, pesan) VALUES (?, 'cv', ?)")->execute([$level, '[Koneksi] ' . $msg]);
    } catch (Throwable $e) {
        error_log('[KONTIVA] resto_log: ' . $e->getMessage());
    }
}

/**
 * Periksa & perbarui alamat restoran (dipanggil tiap menit oleh kontiva-sync-workers).
 * - Alamat sekarang menjawab → simpan status OK.
 * - Tidak menjawab & mode otomatis → coba kandidat IP terbaru; pakai yang menjawab sebagai kamera.
 */
function resto_refresh(PDO $pdo): array {
    $cams = resto_cameras($pdo);
    if (!$cams) {
        $status = ['state' => 'unused', 'checked_at' => time()];
        saveSetting('resto_link_status', json_encode($status));
        return $status;
    }
    $port = resto_uri_port((string)$cams[0]['source_uri']);
    $prev = resto_status();
    $current = resto_current_host();
    $probe = null;

    if ($current !== '') {
        $probe = resto_probe($current, $port);
        if ($probe['ok']) {
            $status = ['state' => 'ok', 'host' => $current, 'port' => $port, 'checked_at' => time(),
                       'ok_since' => (($prev['state'] ?? '') === 'ok' ? ($prev['ok_since'] ?? time()) : time()),
                       'message' => $probe['message']];
            if (($prev['state'] ?? '') !== 'ok') resto_log($pdo, 'INFO', "Kamera restoran terhubung di {$current}:{$port}.");
            saveSetting('resto_link_status', json_encode($status));
            return $status;
        }
    }

    if (resto_host_mode() === 'auto') {
        foreach (resto_candidates() as $ip => $seen) {
            if ($ip === $current || time() - $seen > RESTO_CANDIDATE_TTL) continue;
            $p = resto_probe($ip, $port, 2.5);
            if ($p['ok']) {
                saveSetting('resto_host', $ip);
                getAllSettings(true);
                $status = ['state' => 'ok', 'host' => $ip, 'port' => $port, 'checked_at' => time(),
                           'ok_since' => time(), 'message' => $p['message']];
                resto_log($pdo, 'INFO', "IP restoran berubah: " . ($current ?: '-') . " → {$ip} (terdeteksi otomatis).");
                saveSetting('resto_link_status', json_encode($status));
                return $status;
            }
        }
    }

    $status = [
        'state' => $current === '' ? 'unknown' : 'down',
        'host' => $current, 'port' => $port, 'checked_at' => time(),
        'down_since' => (($prev['state'] ?? '') === 'down' ? ($prev['down_since'] ?? time()) : time()),
        'message' => $current === ''
            ? 'IP restoran belum diketahui. Buka web dari iPad kasir (Wi-Fi restoran) atau isi alamat manual.'
            : ($probe['message'] ?? 'Tidak terhubung.'),
    ];
    if (($prev['state'] ?? '') === 'ok') resto_log($pdo, 'WARNING', "Kamera restoran tidak terjangkau di {$current}:{$port}: {$status['message']}");
    saveSetting('resto_link_status', json_encode($status));
    return $status;
}
