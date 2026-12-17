<?php
/**
 * config/database.php — Konfigurasi Database PDO
 * Sistem KONTIVA — Ayam Bang Jungko
 *
 * Guard: file ini tidak boleh diakses langsung.
 * Load .env otomatis, support MySQL + SQLite fallback.
 */

// Guard: hanya bisa di-include dari dalam aplikasi
defined('KONTIVA_APP') or define('KONTIVA_APP', true);

// ---- Load .env ----
if (!function_exists('kontiva_load_env')) {
    function kontiva_load_env(): void {
        static $loaded = false;
        if ($loaded) return;

        $envPath = __DIR__ . '/../.env';
        if (!file_exists($envPath)) return;

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            if (strpos($line, '=') === false) continue;
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v, " \t\n\r\0\x0B\"'");
            if (!getenv($k)) { // jangan override env yang sudah diset sistem
                putenv("$k=$v");
                $_ENV[$k] = $v;
            }
        }
        $loaded = true;
    }
}
kontiva_load_env();

// ---- Timezone global ----
date_default_timezone_set(getenv('TIMEZONE') ?: 'Asia/Jakarta');

// ---- Konstanta koneksi ----
define('DB_DRIVER', getenv('DB_DRIVER') ?: 'mysql');
define('DB_HOST',   getenv('DB_HOST')   ?: '127.0.0.1');
define('DB_PORT',   getenv('DB_PORT')   ?: '3306');
define('DB_NAME',   getenv('DB_NAME')   ?: 'analisa_pengunjung');
define('DB_USER',   getenv('DB_USER')   ?: 'root');
define('DB_PASS',   getenv('DB_PASS')   ?: '');

define('SQLITE_FILE', __DIR__ . '/../database/analisa_pengunjung.sqlite');

// ---- Singleton PDO connection ----
function getDBConnection(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $driver = DB_DRIVER;

    if ($driver === 'mysql') {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            // Timezone koneksi MySQL = WIB
            $pdo->exec("SET time_zone = '+07:00'");
            $pdo->exec("SET NAMES utf8mb4");
            return $pdo;
        } catch (PDOException $e) {
            error_log("Koneksi MySQL gagal (" . $e->getMessage() . "), beralih ke SQLite.");
            $driver = 'sqlite';
        }
    }

    // SQLite fallback
    $dbDir = dirname(SQLITE_FILE);
    if (!is_dir($dbDir)) mkdir($dbDir, 0755, true);

    $isNew = !file_exists(SQLITE_FILE) || filesize(SQLITE_FILE) === 0;
    $pdo = new PDO("sqlite:" . SQLITE_FILE, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("PRAGMA foreign_keys = ON;");
    $pdo->exec("PRAGMA journal_mode = WAL;");

    if ($isNew) {
        initializeSQLiteDatabase($pdo);
    }

    return $pdo;
}

// ---- Inisialisasi SQLite (hanya saat DB baru) ----
function initializeSQLiteDatabase(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id TEXT PRIMARY KEY,
        email TEXT UNIQUE NOT NULL,
        username TEXT UNIQUE,
        password_hash TEXT NOT NULL,
        full_name TEXT NOT NULL,
        nama_lengkap TEXT,
        role TEXT NOT NULL DEFAULT 'developer',
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
        last_login TEXT
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS cameras (
        id TEXT PRIMARY KEY,
        name TEXT NOT NULL,
        location TEXT NOT NULL,
        source_type TEXT NOT NULL DEFAULT 'VIDEO_FILE',
        source_uri TEXT NOT NULL,
        resolution_width INTEGER NOT NULL DEFAULT 1280,
        resolution_height INTEGER NOT NULL DEFAULT 720,
        fps INTEGER NOT NULL DEFAULT 25,
        line_coords TEXT NOT NULL DEFAULT '{}',
        confidence_threshold REAL DEFAULT 0.35,
        model_versi TEXT DEFAULT 'yolov8n',
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NOT NULL DEFAULT (datetime('now', '+7 hours'))
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS counting_events (
        id TEXT PRIMARY KEY,
        camera_id TEXT NOT NULL,
        session_id TEXT,
        event_timestamp TEXT NOT NULL,
        direction TEXT NOT NULL,
        count_value INTEGER NOT NULL DEFAULT 1,
        track_id INTEGER,
        confidence REAL DEFAULT 0.85,
        source_mode TEXT NOT NULL DEFAULT 'LIVE',
        metadata_json TEXT,
        created_at TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
        FOREIGN KEY (camera_id) REFERENCES cameras(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ce_timestamp ON counting_events (event_timestamp)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ce_direction ON counting_events (direction)");

    $pdo->exec("CREATE TABLE IF NOT EXISTS system_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        level TEXT NOT NULL DEFAULT 'INFO',
        message TEXT NOT NULL,
        source TEXT NOT NULL DEFAULT 'SYSTEM',
        created_at TEXT NOT NULL DEFAULT (datetime('now', '+7 hours'))
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS log_sistem (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        timestamp TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
        level TEXT NOT NULL DEFAULT 'INFO',
        sumber TEXT NOT NULL DEFAULT 'system',
        pesan TEXT NOT NULL
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS heartbeat_sistem (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        id_kamera TEXT NOT NULL,
        timestamp TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
        status_stream TEXT NOT NULL DEFAULT 'offline',
        fps REAL DEFAULT 0,
        latency_ms REAL DEFAULT 0,
        cpu_percent REAL DEFAULT 0,
        ram_percent REAL DEFAULT 0,
        total_frame_diproses INTEGER DEFAULT 0
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL,
        ip_address TEXT NOT NULL,
        attempted_at TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
        success INTEGER NOT NULL DEFAULT 0
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
        setting_key TEXT PRIMARY KEY,
        setting_value TEXT NOT NULL,
        updated_at TEXT DEFAULT (datetime('now', '+7 hours'))
    )");

    // Seed data master
    seedSQLiteMasterData($pdo);
}

function seedSQLiteMasterData(PDO $pdo): void {
    $hash = password_hash('admin123', PASSWORD_BCRYPT);
    $pdo->prepare("INSERT OR IGNORE INTO users (id, email, username, password_hash, full_name, nama_lengkap, role)
        VALUES (?, ?, ?, ?, ?, ?, ?)")
        ->execute(['usr-001', 'admin@ayambangjungko.com', 'admin', $hash, 'Admin Developer', 'Admin Developer', 'developer']);

    $lc1 = json_encode(['x1' => 120, 'y1' => 380, 'x2' => 1160, 'y2' => 380, 'direction_in' => 'down', 'offset' => 35]);
    $pdo->prepare("INSERT OR IGNORE INTO cameras (id, name, location, source_type, source_uri, line_coords) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute(['cam-1', 'CCTV Pintu Masuk Utama', 'Area Pintu Masuk Restoran', 'VIDEO_FILE', 'samples/video_sample.mp4', $lc1]);

    $lc2 = json_encode(['x1' => 80, 'y1' => 280, 'x2' => 600, 'y2' => 280, 'direction_in' => 'down', 'offset' => 25]);
    $pdo->prepare("INSERT OR IGNORE INTO cameras (id, name, location, source_type, source_uri, line_coords) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute(['cam-2', 'CCTV Area Dining Lantai 2', 'Tangga Lantai 2', 'VIDEO_FILE', 'samples/video_sample.mp4', $lc2]);

    $defaults = [
        'restaurant_name' => 'Ayam Bang Jungko', 'restaurant_tagline' => 'Spesialis Ayam Goreng & Bakar',
        'restaurant_logo' => '', 'logo_scale' => '100', 'logo_shape' => 'rounded-xl', 'logo_bg' => 'white',
        'branch_name' => 'Cabang Utama', 'capacity_dine_in' => '50', 'daily_target' => '300',
        'opening_time' => '10:00', 'closing_time' => '22:00', 'auto_operating_hours' => '1',
        'store_status' => 'closed', 'timezone' => 'Asia/Jakarta', 'timezone_label' => 'WIB (Asia/Jakarta)',
        'time_format' => '24', 'language' => 'id', 'detection_sound' => '0',
    ];
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)");
    foreach ($defaults as $k => $v) $stmt->execute([$k, $v]);

    $pdo->exec("INSERT OR IGNORE INTO log_sistem (level, sumber, pesan) VALUES ('INFO', 'system', 'Basis data KONTIVA berhasil diinisialisasi.')");
}

// ---- Settings helpers (dual-compat MySQL & SQLite) ----
$GLOBALS['_DEFAULT_SETTINGS'] = [
    'timezone'           => 'Asia/Jakarta',
    'timezone_label'     => 'WIB (Asia/Jakarta)',
    'time_format'        => '24',
    'language'           => 'id',
    'restaurant_name'    => 'Ayam Bang Jungko',
    'restaurant_tagline' => 'Spesialis Ayam Goreng & Bakar',
    'restaurant_logo'    => '',
    'logo_scale'         => '100',
    'logo_shape'         => 'rounded-xl',
    'logo_bg'            => 'white',
    'branch_name'        => 'Cabang Utama',
    'capacity_dine_in'   => '50',
    'daily_target'       => '300',
    'opening_time'       => '10:00',
    'closing_time'       => '22:00',
    'auto_operating_hours'   => '1',
    'store_status'           => 'closed',
    'operating_hours_filter' => '1',
    'detection_sound'        => '0',
];

function initSettingsTable(PDO $pdo): void {
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
            setting_key TEXT PRIMARY KEY,
            setting_value TEXT NOT NULL,
            updated_at TEXT DEFAULT (datetime('now', '+7 hours'))
        )");
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $stmt = $pdo->prepare("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)");
    }
    foreach ($GLOBALS['_DEFAULT_SETTINGS'] as $k => $v) {
        $stmt->execute([$k, (string)$v]);
    }
}

function getAllSettings(bool $refresh = false): array {
    static $cached = null;
    if ($cached !== null && !$refresh) return $cached;

    $settings = $GLOBALS['_DEFAULT_SETTINGS'];
    try {
        $pdo = getDBConnection();
        initSettingsTable($pdo);
        $rows = $pdo->query("SELECT setting_key, setting_value FROM app_settings")->fetchAll();
        foreach ($rows as $r) {
            $settings[$r['setting_key']] = $r['setting_value'];
        }
    } catch (Exception $e) {
        // fallback ke default
    }
    $cached = $settings;
    return $cached;
}

function getSetting(string $key, $default = null) {
    return getAllSettings()[$key] ?? $default;
}

function saveSetting(string $key, string $value): bool {
    try {
        $pdo = getDBConnection();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare(
                "INSERT INTO app_settings (setting_key, setting_value, updated_at)
                 VALUES (?, ?, datetime('now', '+7 hours'))
                 ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = datetime('now', '+7 hours')"
            );
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO app_settings (setting_key, setting_value, updated_at)
                 VALUES (:k, :v, NOW())
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()"
            );
            $stmt->bindParam(':k', $key);
            $stmt->bindParam(':v', $value);
            $res = $stmt->execute();
            if ($res) getAllSettings(true);
            return $res;
        }

        $res = $stmt->execute([$key, $value]);
        if ($res) getAllSettings(true);
        return $res;
    } catch (Exception $e) {
        error_log('[KONTIVA] saveSetting error: ' . $e->getMessage());
        return false;
    }
}

// ---- Environment & Vision URL helpers ----
function isProductionEnv(): bool {
    return strtolower(trim((string)(getenv('APP_ENV') ?: 'development'))) === 'production';
}

function getVisionBaseUrl(): string {
    $url = trim((string)(getenv('VISION_BASE_URL') ?: 'http://127.0.0.1:8080'));
    if ($url === '') {
        $url = 'http://127.0.0.1:8080';
    }
    return rtrim($url, '/');
}

function resolveDefaultCameraId(PDO $pdo): ?string {
    try {
        $row = $pdo->query("SELECT id FROM cameras ORDER BY is_active DESC, created_at ASC LIMIT 1")->fetch();
        return $row ? (string)$row['id'] : null;
    } catch (Exception $e) {
        return null;
    }
}

function fetchLiveWorkerStatus(?string $visionBaseUrl = null, int $timeoutMs = 1500): array {
    $base = $visionBaseUrl ? rtrim($visionBaseUrl, '/') : getVisionBaseUrl();
    $host = strtolower((string)(parse_url($base, PHP_URL_HOST) ?? ''));
    $isLocal = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
    $connectMs = $isLocal ? min(250, $timeoutMs) : $timeoutMs;
    $totalMs = $isLocal ? min(600, $timeoutMs) : $timeoutMs;

    $ch = curl_init("{$base}/status");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT_MS, $totalMs);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, $connectMs);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($code === 200 && $resp) {
        $json = json_decode($resp, true);
        if (is_array($json)) {
            $paused  = !empty($json['paused']);
            $active  = !empty($json['is_active']);
            return [
                'reachable' => true,
                'running'   => $active,
                'paused'    => $paused,
                'status'    => $active ? 'ONLINE' : ($paused ? 'PAUSED' : 'STANDBY'),
                'fps'       => (float)($json['fps'] ?? 0.0),
                'camera_id' => $json['camera_id'] ?? null,
                'stats'     => $json,
                'error'     => null,
            ];
        }
    }

    return [
        'reachable' => false,
        'running'   => false,
        'paused'    => false,
        'status'    => 'OFFLINE',
        'fps'       => 0.0,
        'camera_id' => null,
        'stats'     => null,
        'error'     => $err ?: ($code > 0 ? "HTTP {$code}" : 'Tidak terjangkau'),
    ];
}

// ---- Timezone global dari settings (after DB ready) ----
// (dipanggil ulang setelah DB settings loaded)
if (function_exists('getSetting')) {
    $tz = getSetting('timezone', 'Asia/Jakarta');
    if ($tz) @date_default_timezone_set($tz);
}
