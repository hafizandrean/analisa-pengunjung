-- ==============================================================================
-- Migration 002: Buat tabel baru untuk RBAC, heartbeat, dan log sistem
-- Idempotent: aman dijalankan berkali-kali
-- ==============================================================================

-- ---- Tabel login_attempts ----
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(255) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `success` TINYINT(1) NOT NULL DEFAULT 0,
    INDEX `idx_attempts_username` (`username`),
    INDEX `idx_attempts_ip` (`ip_address`),
    INDEX `idx_attempts_time` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- Tabel heartbeat_sistem ----
CREATE TABLE IF NOT EXISTS `heartbeat_sistem` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `id_kamera` VARCHAR(50) NOT NULL,
    `timestamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `status_stream` ENUM('online','offline','error') NOT NULL DEFAULT 'offline',
    `fps` FLOAT DEFAULT 0,
    `latency_ms` FLOAT DEFAULT 0,
    `cpu_percent` FLOAT DEFAULT 0,
    `ram_percent` FLOAT DEFAULT 0,
    `total_frame_diproses` INT DEFAULT 0,
    INDEX `idx_heartbeat_timestamp` (`timestamp`),
    INDEX `idx_heartbeat_kamera` (`id_kamera`),
    INDEX `idx_heartbeat_kamera_time` (`id_kamera`, `timestamp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- Tabel log_sistem (baru, terpisah dari system_logs lama) ----
CREATE TABLE IF NOT EXISTS `log_sistem` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `timestamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `level` ENUM('INFO','WARNING','ERROR') NOT NULL DEFAULT 'INFO',
    `sumber` ENUM('cv','api','db','auth','system') NOT NULL DEFAULT 'system',
    `pesan` TEXT NOT NULL,
    INDEX `idx_log_timestamp` (`timestamp`),
    INDEX `idx_log_level` (`level`),
    INDEX `idx_log_sumber` (`sumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- Tabel app_settings (pastikan ada, dual-compat) ----
CREATE TABLE IF NOT EXISTS `app_settings` (
    `setting_key` VARCHAR(100) NOT NULL PRIMARY KEY,
    `setting_value` TEXT NOT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tambah setting baru jika belum ada
INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`) VALUES
('restaurant_name', 'Ayam Bang Jungko'),
('restaurant_tagline', 'Spesialis Ayam Goreng & Bakar'),
('restaurant_logo', ''),
('logo_scale', '100'),
('logo_shape', 'rounded-xl'),
('logo_bg', 'white'),
('branch_name', 'Cabang Utama'),
('capacity_dine_in', '50'),
('daily_target', '300'),
('opening_time', '10:00'),
('closing_time', '22:00'),
('auto_operating_hours', '1'),
('store_status', 'closed'),
('timezone', 'Asia/Jakarta'),
('timezone_label', 'WIB (Asia/Jakarta)'),
('time_format', '24'),
('language', 'id'),
('detection_sound', '0');
