<?php
/**
 * database/init_full_schema.php — Inisialisasi Skema Lengkap KONTIVA
 * Jalankan: php database/init_full_schema.php
 * 
 * Membuat semua tabel yang dibutuhkan (idempotent) dan menjalankan
 * migration 001 & 002 secara langsung via PHP/PDO.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only.'); }

define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';

function cliLog(string $msg, string $type = 'INFO'): void {
    $colors = ['INFO' => "\033[36m", 'OK' => "\033[32m", 'WARN' => "\033[33m", 'ERROR' => "\033[31m", 'RESET' => "\033[0m"];
    echo ($colors[$type] ?? '') . "[{$type}] " . $colors['RESET'] . $msg . PHP_EOL;
}

cliLog("KONTIVA — Full Schema Initializer", 'INFO');

try {
    $pdo = getDBConnection();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    cliLog("Driver: {$driver}", 'INFO');

    $isSqlite = ($driver === 'sqlite');

    // =====================================================
    // 1. TABEL USERS (lengkap dengan kolom baru)
    // =====================================================
    if ($isSqlite) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id TEXT PRIMARY KEY,
            email TEXT UNIQUE NOT NULL,
            username TEXT UNIQUE,
            password_hash TEXT NOT NULL,
            full_name TEXT NOT NULL DEFAULT '',
            nama_lengkap TEXT,
            role TEXT NOT NULL DEFAULT 'developer',
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
            last_login TEXT
        )");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `users` (
            `id` VARCHAR(50) NOT NULL PRIMARY KEY,
            `email` VARCHAR(255) NOT NULL UNIQUE,
            `username` VARCHAR(50) UNIQUE DEFAULT NULL,
            `password_hash` VARCHAR(255) NOT NULL,
            `full_name` VARCHAR(100) NOT NULL DEFAULT '',
            `nama_lengkap` VARCHAR(100) DEFAULT NULL,
            `role` ENUM('owner','developer') NOT NULL DEFAULT 'developer',
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `last_login` DATETIME DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    cliLog("Tabel users OK", 'OK');

    // =====================================================
    // 2. TABEL CAMERAS (lengkap dengan kolom AI)
    // =====================================================
    if ($isSqlite) {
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
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `cameras` (
            `id` VARCHAR(50) NOT NULL PRIMARY KEY,
            `name` VARCHAR(100) NOT NULL,
            `location` VARCHAR(100) NOT NULL,
            `source_type` VARCHAR(50) NOT NULL DEFAULT 'VIDEO_FILE',
            `source_uri` VARCHAR(500) NOT NULL,
            `resolution_width` INT NOT NULL DEFAULT 1280,
            `resolution_height` INT NOT NULL DEFAULT 720,
            `fps` INT NOT NULL DEFAULT 25,
            `line_coords` TEXT NOT NULL,
            `confidence_threshold` FLOAT DEFAULT 0.35,
            `model_versi` VARCHAR(50) DEFAULT 'yolov8n',
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    cliLog("Tabel cameras OK", 'OK');

    // =====================================================
    // 3. TABEL COUNTING_EVENTS
    // =====================================================
    if ($isSqlite) {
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
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ce_cam_date ON counting_events (camera_id, event_timestamp)");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `counting_events` (
            `id` VARCHAR(50) NOT NULL PRIMARY KEY,
            `camera_id` VARCHAR(50) NOT NULL,
            `session_id` VARCHAR(50) NULL,
            `event_timestamp` DATETIME NOT NULL,
            `direction` VARCHAR(10) NOT NULL,
            `count_value` INT NOT NULL DEFAULT 1,
            `track_id` INT NULL,
            `confidence` FLOAT DEFAULT 0.85,
            `source_mode` VARCHAR(50) NOT NULL DEFAULT 'LIVE',
            `metadata_json` TEXT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_ce_timestamp` (`event_timestamp`),
            INDEX `idx_ce_direction` (`direction`),
            INDEX `idx_ce_cam_date` (`camera_id`, `event_timestamp`),
            CONSTRAINT `fk_ce_camera` FOREIGN KEY (`camera_id`) REFERENCES `cameras` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    cliLog("Tabel counting_events OK", 'OK');

    // =====================================================
    // 4. TABEL SYSTEM_LOGS (lama, dipertahankan)
    // =====================================================
    if ($isSqlite) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS system_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            level TEXT NOT NULL DEFAULT 'INFO',
            message TEXT NOT NULL,
            source TEXT NOT NULL DEFAULT 'SYSTEM',
            created_at TEXT NOT NULL DEFAULT (datetime('now', '+7 hours'))
        )");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `system_logs` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `level` VARCHAR(20) NOT NULL DEFAULT 'INFO',
            `message` TEXT NOT NULL,
            `source` VARCHAR(50) NOT NULL DEFAULT 'SYSTEM',
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    cliLog("Tabel system_logs OK", 'OK');

    // =====================================================
    // 5. TABEL LOG_SISTEM (baru)
    // =====================================================
    if ($isSqlite) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS log_sistem (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            timestamp TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
            level TEXT NOT NULL DEFAULT 'INFO',
            sumber TEXT NOT NULL DEFAULT 'system',
            pesan TEXT NOT NULL
        )");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ls_timestamp ON log_sistem (timestamp)");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `log_sistem` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `timestamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `level` ENUM('INFO','WARNING','ERROR') NOT NULL DEFAULT 'INFO',
            `sumber` ENUM('cv','api','db','auth','system') NOT NULL DEFAULT 'system',
            `pesan` TEXT NOT NULL,
            INDEX `idx_ls_timestamp` (`timestamp`),
            INDEX `idx_ls_level` (`level`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    cliLog("Tabel log_sistem OK", 'OK');

    // =====================================================
    // 6. TABEL HEARTBEAT_SISTEM (baru)
    // =====================================================
    if ($isSqlite) {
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
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_hb_timestamp ON heartbeat_sistem (timestamp)");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `heartbeat_sistem` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `id_kamera` VARCHAR(50) NOT NULL,
            `timestamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `status_stream` ENUM('online','offline','error') NOT NULL DEFAULT 'offline',
            `fps` FLOAT DEFAULT 0,
            `latency_ms` FLOAT DEFAULT 0,
            `cpu_percent` FLOAT DEFAULT 0,
            `ram_percent` FLOAT DEFAULT 0,
            `total_frame_diproses` INT DEFAULT 0,
            INDEX `idx_hb_timestamp` (`timestamp`),
            INDEX `idx_hb_kamera` (`id_kamera`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    cliLog("Tabel heartbeat_sistem OK", 'OK');

    // =====================================================
    // 7. TABEL LOGIN_ATTEMPTS (baru)
    // =====================================================
    if ($isSqlite) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL,
            ip_address TEXT NOT NULL,
            attempted_at TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
            success INTEGER NOT NULL DEFAULT 0
        )");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `login_attempts` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `username` VARCHAR(255) NOT NULL,
            `ip_address` VARCHAR(45) NOT NULL,
            `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `success` TINYINT(1) NOT NULL DEFAULT 0,
            INDEX `idx_la_username` (`username`),
            INDEX `idx_la_time` (`attempted_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    cliLog("Tabel login_attempts OK", 'OK');

    // =====================================================
    // 8. TABEL APP_SETTINGS
    // =====================================================
    if ($isSqlite) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS app_settings (
            setting_key TEXT PRIMARY KEY,
            setting_value TEXT NOT NULL,
            updated_at TEXT DEFAULT (datetime('now', '+7 hours'))
        )");
    } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `app_settings` (
            `setting_key` VARCHAR(100) NOT NULL PRIMARY KEY,
            `setting_value` TEXT NOT NULL,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    cliLog("Tabel app_settings OK", 'OK');

    // =====================================================
    // 9. SEED DATA MASTER (idempotent)
    // =====================================================
    // Kamera default
    $lc1 = json_encode(['x1' => 120, 'y1' => 380, 'x2' => 1160, 'y2' => 380, 'direction_in' => 'down', 'offset' => 35]);
    $lc2 = json_encode(['x1' => 80, 'y1' => 280, 'x2' => 600, 'y2' => 280, 'direction_in' => 'down', 'offset' => 25]);

    if ($isSqlite) {
        $pdo->prepare("INSERT OR IGNORE INTO cameras (id, name, location, source_type, source_uri, line_coords) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute(['cam-1', 'CCTV Pintu Masuk Utama', 'Area Pintu Masuk Restoran', 'VIDEO_FILE', 'samples/video_sample.mp4', $lc1]);
        $pdo->prepare("INSERT OR IGNORE INTO cameras (id, name, location, source_type, source_uri, line_coords) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute(['cam-2', 'CCTV Area Dining Lantai 2', 'Tangga Lantai 2', 'VIDEO_FILE', 'samples/video_sample.mp4', $lc2]);
    } else {
        $pdo->prepare("INSERT IGNORE INTO cameras (id, name, location, source_type, source_uri, line_coords) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute(['cam-1', 'CCTV Pintu Masuk Utama', 'Area Pintu Masuk Restoran', 'VIDEO_FILE', 'samples/video_sample.mp4', $lc1]);
        $pdo->prepare("INSERT IGNORE INTO cameras (id, name, location, source_type, source_uri, line_coords) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute(['cam-2', 'CCTV Area Dining Lantai 2', 'Tangga Lantai 2', 'VIDEO_FILE', 'samples/video_sample.mp4', $lc2]);
    }
    cliLog("Seed kamera OK", 'OK');

    // Settings defaults
    $defaults = [
        'restaurant_name' => 'Ayam Bang Jungko', 'restaurant_tagline' => 'Spesialis Ayam Goreng & Bakar',
        'restaurant_logo' => '', 'logo_scale' => '100', 'logo_shape' => 'rounded-xl', 'logo_bg' => 'white',
        'branch_name' => 'Cabang Utama', 'capacity_dine_in' => '50', 'daily_target' => '300',
        'opening_time' => '10:00', 'closing_time' => '22:00', 'auto_operating_hours' => '1',
        'store_status' => 'closed', 'timezone' => 'Asia/Jakarta', 'timezone_label' => 'WIB (Asia/Jakarta)',
        'time_format' => '24', 'language' => 'id', 'detection_sound' => '0',
    ];
    $stmtS = $isSqlite
        ? $pdo->prepare("INSERT OR IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)")
        : $pdo->prepare("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (?, ?)");
    foreach ($defaults as $k => $v) $stmtS->execute([$k, $v]);
    cliLog("Seed settings OK", 'OK');

    // Log awal
    if ($isSqlite) {
        $pdo->exec("INSERT OR IGNORE INTO log_sistem (level, sumber, pesan) VALUES ('INFO', 'system', 'Skema KONTIVA berhasil diinisialisasi.')");
    } else {
        try {
            $pdo->exec("INSERT INTO log_sistem (level, sumber, pesan) VALUES ('INFO', 'system', 'Skema KONTIVA berhasil diinisialisasi.')");
        } catch(Exception $e) {}
    }

    cliLog("", 'INFO');
    cliLog("====================================", 'OK');
    cliLog("Inisialisasi skema selesai!", 'OK');
    cliLog("====================================", 'OK');
    cliLog("Jalankan berikutnya: php database/seed_users.php", 'INFO');

} catch (Exception $e) {
    cliLog("Error: " . $e->getMessage(), 'ERROR');
    exit(1);
}
