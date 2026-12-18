<?php
/**
 * API CCTV Scanner & Connection Tester
 * /api/cctv_scanner.php
 * 
 * Fitur:
 * 1. Test Connection: Menguji apakah alamat RTSP / IP Kamera dapat dijangkau dan merespons.
 * 2. Brand Presets: Menyediakan template URL RTSP untuk berbagai merek CCTV populer (Hikvision, Dahua, Tapo, Bardi, dll).
 * 3. Network Scanner: Memindai IP lokal (Wi-Fi / LAN) untuk menemukan CCTV yang aktif.
 */

define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
// Restoran (owner/kasir) & Tim IT boleh menambah kamera sendiri
require_role(['owner', 'kasir', 'developer']);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

// Daftar Preset Merek CCTV Populer
$cctvPresets = [
    'HIKVISION' => [
        'name' => 'Hikvision / HiLook / Ezviz',
        'type' => 'RTSP',
        'default_port' => 554,
        'format' => 'rtsp://{username}:{password}@{ip}:{port}/Streaming/Channels/{channel}01',
        'description' => 'Merek Hikvision, HiLook, dan Ezviz menggunakan port RTSP default 554.',
        'help' => 'Channel 1 Utama: 101, Sub-stream: 102'
    ],
    'DAHUA' => [
        'name' => 'Dahua / Imou',
        'type' => 'RTSP',
        'default_port' => 554,
        'format' => 'rtsp://{username}:{password}@{ip}:{port}/cam/realmonitor?channel={channel}&subtype=0',
        'description' => 'Merek Dahua dan Imou menggunakan endpoint realmonitor.',
        'help' => 'Channel default: 1, Subtype 0 (Main Stream HD)'
    ],
    'TAPO' => [
        'name' => 'TP-Link Tapo',
        'type' => 'RTSP',
        'default_port' => 554,
        'format' => 'rtsp://{username}:{password}@{ip}:{port}/stream1',
        'description' => 'Kamera Wi-Fi TP-Link Tapo (C200, C210, TC70, dll).',
        'help' => 'Aktifkan "Camera Account" di aplikasi Tapo > Advanced Settings > Camera Account.'
    ],
    'BARDI' => [
        'name' => 'Bardi / Tuya / Smart Life',
        'type' => 'RTSP',
        'default_port' => 554,
        'format' => 'rtsp://{username}:{password}@{ip}:{port}/live/ch0',
        'description' => 'Kamera pintar berbasis Tuya / Bardi Smart Home.',
        'help' => 'Pastikan fitur ONVIF/PC View aktif di aplikasi Bardi.'
    ],
    'XIONGMAI' => [
        'name' => 'XiongMai / XMeye / Topsvision / SPC',
        'type' => 'RTSP',
        'default_port' => 554,
        'format' => 'rtsp://{username}:{password}@{ip}:{port}/user={username}_password={password}_channel={channel}_stream=0.sdp',
        'description' => 'DVR/NVR populer merek XiongMai, Topsvision, XMeye, SPC, dan Glenz.',
        'help' => 'Format standar XMeye: /user={user}_password={pass}_channel=1_stream=0.sdp'
    ],
    'UNIVIEW' => [
        'name' => 'Uniview (UNV)',
        'type' => 'RTSP',
        'default_port' => 554,
        'format' => 'rtsp://{username}:{password}@{ip}:{port}/unicast/c{channel}/s0/live',
        'description' => 'Kamera IP dan NVR profesional merek Uniview (UNV).',
        'help' => 'Format stream utama Uniview: /unicast/c1/s0/live'
    ],
    'REOLINK' => [
        'name' => 'Reolink',
        'type' => 'RTSP',
        'default_port' => 554,
        'format' => 'rtsp://{username}:{password}@{ip}:{port}/h264Preview_{channel_padded}_main',
        'description' => 'Kamera Wi-Fi dan PoE merek Reolink.',
        'help' => 'Aktifkan RTSP di menu Network > Advanced > Server Settings di aplikasi Reolink.'
    ],
    'IP_WEBCAM_HP' => [
        'name' => 'HP Smartphone (IP Webcam via Wi-Fi)',
        'type' => 'HTTP_STREAM',
        'default_port' => 8080,
        'format' => 'http://{ip}:{port}/video',
        'description' => 'Gunakan smartphone sebagai kamera CCTV restoran dengan aplikasi "IP Webcam" (gratis).',
        'help' => 'Install aplikasi "IP Webcam" di Android, klik "Start Server", lalu masukkan alamat IP yang muncul di layar HP.'
    ],
    'DROIDCAM' => [
        'name' => 'HP Smartphone (DroidCam via Wi-Fi / USB / Bluetooth)',
        'type' => 'HTTP_STREAM',
        'default_port' => 4747,
        'format' => 'http://{ip}:{port}/video',
        'description' => 'Gunakan smartphone sebagai kamera CCTV dengan aplikasi DroidCam.',
        'help' => 'Install DroidCam di Android/iPhone, buka aplikasi, masukkan IP Wi-Fi & port 4747 ke sini.'
    ],
    'WEBCAM_USB' => [
        'name' => 'Webcam USB / Kamera Laptop (Kabel USB)',
        'type' => 'WEBCAM',
        'format' => '{device_index}',
        'description' => 'Kamera USB plug-and-play atau webcam bawaan komputer.',
        'help' => 'Gunakan index 0 untuk kamera bawaan, atau 1 untuk webcam USB eksternal.'
    ],
    'MANUAL_RTSP' => [
        'name' => 'Kamera IP Lainnya (RTSP Kustom)',
        'type' => 'RTSP',
        'default_port' => 554,
        'format' => 'rtsp://{username}:{password}@{ip}:{port}/live',
        'description' => 'Kamera IP umum yang mendukung standar protokol RTSP / ONVIF.'
    ],
    'VIDEO_FILE' => [
        'name' => 'File Rekaman Video (MP4 / Uji Coba)',
        'type' => 'VIDEO_FILE',
        'format' => '{path}',
        'description' => 'Memutar file video rekaman untuk simulasi atau kalibrasi garis pintu.'
    ]
];

/**
 * Mendeteksi merek kamera IP dari header WWW-Authenticate / Server pada respon RTSP DESCRIBE.
 */
function detectRtspBrandFromHeaders(string $headers, string $ip): array {
    $lower = strtolower($headers);
    if (str_contains($lower, 'tp-link') || str_contains($lower, 'tapo')) {
        return [
            'type' => 'TAPO',
            'brand_guess' => 'TP-Link Tapo',
            'default_uri' => "rtsp://{$ip}:554/stream1",
        ];
    }
    if (str_contains($lower, 'hikvision') || str_contains($lower, 'hilook') || str_contains($lower, 'ezviz')) {
        return [
            'type' => 'HIKVISION',
            'brand_guess' => 'Kamera Hikvision / Ezviz',
            'default_uri' => "rtsp://{$ip}:554/Streaming/Channels/101",
        ];
    }
    if (str_contains($lower, 'dahua') || str_contains($lower, 'imou')) {
        return [
            'type' => 'DAHUA',
            'brand_guess' => 'Kamera Dahua / Imou',
            'default_uri' => "rtsp://{$ip}:554/cam/realmonitor?channel=1&subtype=0",
        ];
    }
    if (str_contains($lower, 'reolink')) {
        return [
            'type' => 'REOLINK',
            'brand_guess' => 'Kamera Reolink',
            'default_uri' => "rtsp://{$ip}:554/h264Preview_01_main",
        ];
    }
    if (str_contains($lower, 'uniview') || str_contains($lower, 'unv')) {
        return [
            'type' => 'UNIVIEW',
            'brand_guess' => 'Kamera Uniview (UNV)',
            'default_uri' => "rtsp://{$ip}:554/unicast/c1/s0/live",
        ];
    }
    return [
        'type' => 'RTSP',
        'brand_guess' => 'Kamera CCTV Toko',
        'default_uri' => "rtsp://{$ip}:554/live",
    ];
}

/**
 * Mengirim satu request RTSP dan membaca header status responnya.
 */
function sendRtspRequest($fp, string $method, string $cleanUri, int $cseq, string $authHeader = ''): array {
    $req = "{$method} {$cleanUri} RTSP/1.0\r\nCSeq: {$cseq}\r\nUser-Agent: AyamBangJungko-CCTV\r\n";
    if ($method === 'DESCRIBE') {
        $req .= "Accept: application/sdp\r\n";
    }
    if ($authHeader !== '') {
        $req .= "Authorization: {$authHeader}\r\n";
    }
    $req .= "\r\n";

    @fwrite($fp, $req);
    $raw = '';
    $deadline = microtime(true) + 1.5;
    while (!feof($fp) && microtime(true) < $deadline) {
        $chunk = @fread($fp, 1024);
        if ($chunk === false || $chunk === '') break;
        $raw .= $chunk;
        if (str_contains($raw, "\r\n\r\n")) break;
    }

    $code = 0;
    if (preg_match('/RTSP\/1\.\d\s+(\d{3})/', $raw, $m)) {
        $code = intval($m[1]);
    }
    return ['code' => $code, 'raw' => $raw];
}

/**
 * Membangun header Authorization RTSP (Digest atau Basic) dari WWW-Authenticate.
 */
function buildRtspAuthHeader(string $rawHeaders, string $method, string $cleanUri, string $user, string $pass): ?string {
    if (preg_match('/WWW-Authenticate:\s*Digest\s+([^\r\n]+)/i', $rawHeaders, $m)) {
        $params = [];
        if (preg_match_all('/(\w+)="([^"]*)"/', $m[1], $kv, PREG_SET_ORDER)) {
            foreach ($kv as $pair) {
                $params[strtolower($pair[1])] = $pair[2];
            }
        }
        $realm = $params['realm'] ?? '';
        $nonce = $params['nonce'] ?? '';
        if ($nonce !== '') {
            $ha1 = md5("{$user}:{$realm}:{$pass}");
            $ha2 = md5("{$method}:{$cleanUri}");
            $response = md5("{$ha1}:{$nonce}:{$ha2}");
            return sprintf(
                'Digest username="%s", realm="%s", nonce="%s", uri="%s", response="%s"',
                $user, $realm, $nonce, $cleanUri, $response
            );
        }
    }
    if (stripos($rawHeaders, 'WWW-Authenticate: Basic') !== false) {
        return 'Basic ' . base64_encode("{$user}:{$pass}");
    }
    return null;
}

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'presets';

    if ($action === 'presets') {
        echo json_encode([
            'success' => true,
            'presets' => $cctvPresets
        ]);
        exit;
    }

    if ($action === 'scan') {
        // Izinkan pemindaian via GET juga
        goto do_scan;
    }
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? 'test';

    // 1. UJI KONEKSI KAMERA (Ping / Socket test)
    if ($action === 'test') {
        $sourceType = $input['source_type'] ?? 'RTSP';
        $uri = trim($input['source_uri'] ?? '');
        // Host khusus "resto" = IP publik restoran (lihat includes/resto_link.php)
        if (resto_uri_uses_token($uri)) {
            if (resto_current_host() === '') {
                echo json_encode(['success' => false, 'error' => 'IP restoran belum diketahui. Buka menu Koneksi Kamera untuk mengaturnya.']);
                exit;
            }
            $uri = resto_resolve_uri($uri);
        }

        if ($uri === '' || $uri === null) {
            echo json_encode(['success' => false, 'error' => 'Alamat kamera tidak boleh kosong']);
            exit;
        }

        // Jika USB Webcam
        if ($sourceType === 'WEBCAM' || is_numeric($uri)) {
            echo json_encode([
                'success' => true,
                'latency_ms' => 1,
                'message' => 'Kamera USB / Webcam terdeteksi pada index ' . intval($uri)
            ]);
            exit;
        }

        // Jika Video File
        if ($sourceType === 'VIDEO_FILE') {
            $absPath = realpath(__DIR__ . '/../' . $uri);
            if ($absPath && file_exists($absPath)) {
                echo json_encode([
                    'success' => true,
                    'latency_ms' => 1,
                    'message' => 'Berkas rekaman video ditemukan (' . round(filesize($absPath) / 1024 / 1024, 2) . ' MB)'
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'error' => 'Berkas video tidak ditemukan di: ' . htmlspecialchars($uri)
                ]);
            }
            exit;
        }

        // Jika RTSP atau HTTP Stream
        $host = '';
        $port = 554;
        $rtspUser = '';
        $rtspPass = '';

        if (preg_match('/^(?:rtsp|http|https):\/\/(?:([^:\/@]+):([^@\/]*)@)?([^\/:]+)(?::(\d+))?/', $uri, $matches)) {
            $rtspUser = urldecode($matches[1] ?? '');
            $rtspPass = urldecode($matches[2] ?? '');
            $host = $matches[3];
            $port = !empty($matches[4]) ? intval($matches[4]) : (strpos($uri, 'http') === 0 ? 8080 : 554);
        } else {
            // Coba ekstrak IP biasa
            if (filter_var($uri, FILTER_VALIDATE_IP)) {
                $host = $uri;
            }
        }

        if (empty($host)) {
            echo json_encode([
                'success' => false,
                'error' => 'Format alamat URL RTSP/IP tidak valid. Contoh: rtsp://admin:admin123@192.168.1.100:554/live'
            ]);
            exit;
        }

        $startTime = microtime(true);
        $errno = 0;
        $errstr = '';
        
        // Coba koneksi socket TCP dengan batas waktu 2 detik
        $fp = @fsockopen($host, $port, $errno, $errstr, 2.0);
        $latency = round((microtime(true) - $startTime) * 1000);

        if ($fp) {
            $diagMsg = "Koneksi ke {$host}:{$port} berhasil ({$latency}ms).";
            $testSuccess = true;
            $detectedBrand = null;

            // Jika port RTSP (554) atau URI rtsp://, uji DESCRIBE agar autentikasi & stream path terverifikasi
            if ($port === 554 || strpos($uri, 'rtsp://') === 0) {
                stream_set_timeout($fp, 1);
                $cleanUri = preg_replace('/:\/\/([^:]+):([^@]*)@/', '://', $uri);
                $descRes = sendRtspRequest($fp, 'DESCRIBE', $cleanUri, 1);
                $code = $descRes['code'];

                if ($descRes['raw'] !== '') {
                    $brandInfo = detectRtspBrandFromHeaders($descRes['raw'], $host);
                    if ($brandInfo['type'] !== 'RTSP') {
                        $detectedBrand = $brandInfo['brand_guess'];
                    }
                }

                if ($code === 401 && $rtspUser !== '') {
                    $authHeader = buildRtspAuthHeader($descRes['raw'], 'DESCRIBE', $cleanUri, $rtspUser, $rtspPass);
                    if ($authHeader !== null) {
                        // Buka ulang koneksi bila kamera menutup socket setelah 401
                        if (feof($fp)) {
                            fclose($fp);
                            $fp = @fsockopen($host, $port, $errno, $errstr, 2.0);
                            if ($fp) stream_set_timeout($fp, 1);
                        }
                        if ($fp) {
                            $authRes = sendRtspRequest($fp, 'DESCRIBE', $cleanUri, 2, $authHeader);
                            $code = $authRes['code'];
                        }
                    }
                }

                if ($code === 200) {
                    $diagMsg = "Layanan RTSP terhubung & autentikasi valid (200 OK)! Kamera siap ditayangkan.";
                } elseif ($code === 401) {
                    $testSuccess = false;
                    $hintBrand = $detectedBrand ? " (Terdeteksi: {$detectedBrand})" : '';
                    $diagMsg = "Port RTSP terhubung, namun Username / Kata Sandi ditolak (401 Unauthorized){$hintBrand}. Klik 'Atur Port / Username' untuk memeriksa Username Camera Account CCTV Anda.";
                } elseif ($code === 404) {
                    $testSuccess = false;
                    $diagMsg = "Autentikasi diterima, tetapi jalur stream RTSP tidak ditemukan (404). Coba ganti pilihan Jenis / Merek Kamera.";
                } elseif ($code > 0) {
                    $diagMsg = "Layanan RTSP merespons (HTTP/RTSP {$code}).";
                } else {
                    // Fallback ke OPTIONS jika kamera tidak membalas DESCRIBE
                    $optRes = sendRtspRequest($fp, 'OPTIONS', $cleanUri, 3);
                    if ($optRes['code'] === 200) {
                        $diagMsg = "Layanan RTSP aktif normal (OPTIONS 200 OK).";
                    }
                }
            } elseif (str_starts_with($uri, 'http://') || str_starts_with($uri, 'https://')) {
                stream_set_timeout($fp, 1);
                $path = parse_url($uri, PHP_URL_PATH) ?: '/';
                $query = parse_url($uri, PHP_URL_QUERY);
                $targetPath = $path . ($query ? "?{$query}" : '');
                @fwrite($fp, "GET {$targetPath} HTTP/1.0\r\nHost: {$host}\r\n\r\n");
                $httpHead = @fread($fp, 256);
                if ($httpHead && preg_match('/HTTP\/1\.\d\s+(\d{3})/', $httpHead, $hm)) {
                    $hCode = intval($hm[1]);
                    if ($hCode >= 200 && $hCode < 400) {
                        $diagMsg = "Stream HTTP kamera aktif & merespons ({$hCode} OK, {$latency}ms)!";
                    } elseif ($hCode === 401) {
                        $testSuccess = false;
                        $diagMsg = "Stream HTTP meminta autentikasi (401 Unauthorized).";
                    } else {
                        $testSuccess = false;
                        $diagMsg = "Port HTTP aktif, namun path stream {$targetPath} mengembalikan HTTP {$hCode}.";
                    }
                }
            }
            fclose($fp);
            echo json_encode([
                'success' => $testSuccess,
                'host' => $host,
                'port' => $port,
                'latency_ms' => $latency,
                'detected_brand' => $detectedBrand,
                'message' => $testSuccess ? $diagMsg : null,
                'error' => $testSuccess ? null : $diagMsg,
            ]);
        } else {
            // Jika port 554 gagal, periksa apakah web port 80 atau 8000 menyala (ala DVR Viewer)
            $hint = "Pastikan CCTV menyala dan komputer berada di jaringan Wi-Fi / LAN yang sama.";
            $fpWeb = @fsockopen($host, 80, $e, $s, 0.5);
            if ($fpWeb) {
                fclose($fpWeb);
                $hint = "Web kamera (port 80) aktif! Namun port RTSP (554) tertutup. Buka menu Web CCTV dan aktifkan fitur RTSP / ONVIF.";
            } else {
                $fpHik = @fsockopen($host, 8000, $e, $s, 0.5);
                if ($fpHik) {
                    fclose($fpHik);
                    $hint = "Port DVR/NVR (8000) aktif! Aktifkan streaming RTSP di pengaturan jaringan DVR/NVR Anda.";
                }
            }

            echo json_encode([
                'success' => false,
                'host' => $host,
                'port' => $port,
                'latency_ms' => $latency,
                'error' => "Kamera di IP {$host}:{$port} tidak merespons ($errstr). {$hint}"
            ]);
        }
        exit;
    }

    // 2. PINDAI CCTV DI JARINGAN LOKAL (Auto-Discovery ala Tuya / Bardi / SADP)
    do_scan:
    if ($action === 'scan' && visionProxyEnabled()) {
        // Di server online, server tidak berada di Wi-Fi restoran: pindai jaringan tidak bermakna.
        echo json_encode([
            'success' => true,
            'cameras' => [],
            'server_mode' => true,
            'message' => 'Server online tidak berada di Wi-Fi restoran. Untuk kamera Tapo, gunakan "Hubungkan lewat Akun Tapo".',
        ]);
        exit;
    }
    if ($action === 'scan') {
        // Ambil IP lokal komputer
        $localIp = getHostByName(getHostName());
        $ipParts = explode('.', $localIp);

        $discovered = [];
        $candidates = [];

        // 1. Ekstrak IP aktif dari tabel ARP Windows/Linux (Sangat Cepat < 50ms)
        $arpOutput = @shell_exec('arp -a');
        if ($arpOutput) {
            preg_match_all('/\b(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})\b/', $arpOutput, $matches);
            if (!empty($matches[1])) {
                foreach ($matches[1] as $ip) {
                    // Filter IP broadcast, multicast, dan localhost
                    $octets = explode('.', $ip);
                    if (count($octets) === 4) {
                        $last = intval($octets[3]);
                        if ($last > 0 && $last < 255 && $octets[0] !== '127' && $octets[0] !== '224' && $octets[0] !== '239' && $octets[0] !== '255') {
                            $candidates[$ip] = true;
                        }
                    }
                }
            }
        }

        // Hapus IP localhost dan SEMUA IP milik komputer ini (dari ipconfig),
        // sekaligus kumpulkan semua subnet LAN/Wi-Fi aktif agar tidak terpaku pada 1 adaptor virtual.
        $myHostIps = ['127.0.0.1' => true, $localIp => true];
        $activeSubnets = [];
        if (count($ipParts) === 4 && $ipParts[0] !== '127' && $ipParts[0] !== '169') {
            $activeSubnets["{$ipParts[0]}.{$ipParts[1]}.{$ipParts[2]}"] = true;
        }

        $ipconfigOut = @shell_exec('ipconfig');
        if ($ipconfigOut) {
            preg_match_all('/(?:IPv4 Address|Alamat IPv4)[^\:]*:\s*([0-9\.]+)/i', $ipconfigOut, $myIps);
            if (!empty($myIps[1])) {
                foreach ($myIps[1] as $rawIp) {
                    $myIp = trim($rawIp);
                    $myHostIps[$myIp] = true;
                    $octs = explode('.', $myIp);
                    if (count($octs) === 4 && $octs[0] !== '127' && $octs[0] !== '169') {
                        $activeSubnets["{$octs[0]}.{$octs[1]}.{$octs[2]}"] = true;
                    }
                }
            }
        }

        // Pindai SELURUH IP (1-254) di setiap subnet lokal aktif. Tabel ARP hanya berisi perangkat
        // yang baru berkomunikasi dengan komputer ini, sehingga kamera dengan IP baru (DHCP) sering terlewat.
        // Probe berjalan paralel (curl_multi), ±1-2 detik untuk beberapa subnet /24.
        foreach (array_keys($activeSubnets) as $subnet) {
            for ($oct = 1; $oct <= 254; $oct++) {
                $candidates["{$subnet}.{$oct}"] = true;
            }
        }

        foreach (array_keys($myHostIps) as $hostIp) {
            unset($candidates[$hostIp]);
        }

        // 3. Uji port kamera secara paralel menggunakan curl_multi (selesai < 0.5 detik)
        $portsToProbe = [554, 4747, 8080, 8000];
        $openByIp = [];

        if (function_exists('curl_multi_init')) {
            $mh = curl_multi_init();
            $handles = [];
            foreach (array_keys($candidates) as $targetIp) {
                foreach ($portsToProbe as $port) {
                    $ch = curl_init("http://{$targetIp}:{$port}/");
                    curl_setopt($ch, CURLOPT_CONNECT_ONLY, true);
                    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, 700); // kamera Wi-Fi (mode hemat daya) kadang lambat membalas
                    curl_setopt($ch, CURLOPT_TIMEOUT_MS, 800);
                    curl_multi_add_handle($mh, $ch);
                    $handles[spl_object_id($ch)] = [$targetIp, $port, $ch];
                }
            }

            $active = null;
            do {
                $mrc = curl_multi_exec($mh, $active);
                if ($active) {
                    curl_multi_select($mh, 0.05);
                }
            } while ($active && $mrc === CURLM_OK);

            while ($info = curl_multi_info_read($mh)) {
                if ($info['msg'] === CURLMSG_DONE && $info['result'] === CURLE_OK) {
                    $oid = spl_object_id($info['handle']);
                    if (isset($handles[$oid])) {
                        [$ip, $port] = $handles[$oid];
                        $openByIp[$ip][$port] = true;
                    }
                }
            }

            foreach ($handles as [$ip, $port, $ch]) {
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
            curl_multi_close($mh);
        } else {
            foreach (array_keys($candidates) as $targetIp) {
                foreach ($portsToProbe as $port) {
                    $fp = @fsockopen($targetIp, $port, $errno, $errstr, 0.12);
                    if ($fp) {
                        fclose($fp);
                        $openByIp[$targetIp][$port] = true;
                    }
                }
            }
        }

        // 4. Identifikasi jenis/merek hanya untuk IP yang port-nya terbuka
        foreach ($openByIp as $targetIp => $openPorts) {
            // Port 554: Standar RTSP (Hikvision, Dahua, Tapo, Bardi, XMeye)
            if (!empty($openPorts[554])) {
                $rawProbe = '';
                $fp = @fsockopen($targetIp, 554, $errno, $errstr, 0.3);
                if ($fp) {
                    stream_set_timeout($fp, 0, 350000);
                    $probeRes = sendRtspRequest($fp, 'DESCRIBE', "rtsp://{$targetIp}:554/", 1);
                    $rawProbe = $probeRes['raw'];
                    fclose($fp);
                }
                $brandInfo = detectRtspBrandFromHeaders($rawProbe, $targetIp);
                $discovered[] = [
                    'ip' => $targetIp,
                    'port' => 554,
                    'type' => $brandInfo['type'],
                    'brand_guess' => $brandInfo['brand_guess'],
                    'service' => 'Siaran Video CCTV',
                    'default_uri' => $brandInfo['default_uri']
                ];
                continue;
            }

            // Port 4747: DroidCam Smartphone (Android / iOS)
            if (!empty($openPorts[4747])) {
                $discovered[] = [
                    'ip' => $targetIp,
                    'port' => 4747,
                    'type' => 'DROIDCAM',
                    'brand_guess' => 'Kamera HP (DroidCam)',
                    'service' => 'Siaran Video HP',
                    'default_uri' => "http://{$targetIp}:4747/video"
                ];
                continue;
            }

            // Port 8080: IP Webcam Smartphone Asli di Wi-Fi
            if (!empty($openPorts[8080])) {
                $fpWebcam = @fsockopen($targetIp, 8080, $errno, $errstr, 0.25);
                if ($fpWebcam) {
                    stream_set_timeout($fpWebcam, 0, 300000);
                    @fwrite($fpWebcam, "GET /video HTTP/1.0\r\nHost: {$targetIp}\r\n\r\n");
                    $respH = (string)@fread($fpWebcam, 256);
                    fclose($fpWebcam);

                    $respLower = strtolower($respH);
                    $isVideoStream = str_contains($respLower, '200 ok')
                        && (str_contains($respLower, 'multipart/x-mixed-replace')
                            || str_contains($respLower, 'image/jpeg')
                            || str_contains($respLower, 'ip webcam')
                            || str_contains($respLower, 'mjpeg'));

                    if ($isVideoStream) {
                        $discovered[] = [
                            'ip' => $targetIp,
                            'port' => 8080,
                            'type' => 'IP_WEBCAM_HP',
                            'brand_guess' => 'Kamera HP (IP Webcam)',
                            'service' => 'Siaran Video HP',
                            'default_uri' => "http://{$targetIp}:8080/video"
                        ];
                        continue;
                    }
                }
            }

            // Port 8000: Port Hikvision SADP / DVR NVR Asli
            if (!empty($openPorts[8000])) {
                $discovered[] = [
                    'ip' => $targetIp,
                    'port' => 554,
                    'type' => 'HIKVISION',
                    'brand_guess' => 'Kamera CCTV Hikvision / DVR',
                    'service' => 'Siaran Video DVR Toko (Port 8000/554)',
                    'default_uri' => "rtsp://{$targetIp}:554/Streaming/Channels/101"
                ];
                continue;
            }
        }

        echo json_encode([
            'success' => true,
            'local_ip' => $localIp,
            'scanned_count' => count($candidates),
            'found_count' => count($discovered),
            'devices' => $discovered,
            'message' => count($discovered) > 0 
                ? 'Ditemukan ' . count($discovered) . ' kamera aktif di Wi-Fi!' 
                : 'Belum ada kamera baru yang terdeteksi otomatis.'
        ]);
        exit;
    }
}

http_response_code(405);
echo json_encode(['error' => 'Metode tidak didukung']);
