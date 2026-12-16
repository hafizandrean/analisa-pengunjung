-- ==============================================================================
-- Migration 001: Tambah kolom RBAC & username ke tabel users + upgrade cameras
-- Idempotent: aman dijalankan berkali-kali
-- ==============================================================================

-- ---- MYSQL ----
-- Tambah kolom username ke users (jika belum ada)
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `username` VARCHAR(50) UNIQUE DEFAULT NULL;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `nama_lengkap` VARCHAR(100) DEFAULT NULL;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `last_login` DATETIME DEFAULT NULL;

-- Isi username dari email (bagian sebelum @) untuk akun lama
UPDATE `users` SET `username` = SUBSTRING_INDEX(`email`, '@', 1) WHERE `username` IS NULL OR `username` = '';

-- Isi nama_lengkap dari full_name (alias)
UPDATE `users` SET `nama_lengkap` = `full_name` WHERE `nama_lengkap` IS NULL OR `nama_lengkap` = '';

-- Migrasi role 'manager' → 'developer'
UPDATE `users` SET `role` = 'developer' WHERE `role` = 'manager';

-- Tambah kolom konfigurasi AI ke cameras (jika belum ada)
ALTER TABLE `cameras` ADD COLUMN IF NOT EXISTS `confidence_threshold` FLOAT DEFAULT 0.35;
ALTER TABLE `cameras` ADD COLUMN IF NOT EXISTS `model_versi` VARCHAR(50) DEFAULT 'yolov8n';

-- Index untuk performa query tren
CREATE INDEX IF NOT EXISTS `idx_counting_events_timestamp` ON `counting_events` (`event_timestamp`);
CREATE INDEX IF NOT EXISTS `idx_counting_events_direction` ON `counting_events` (`direction`);
CREATE INDEX IF NOT EXISTS `idx_counting_events_camera_date` ON `counting_events` (`camera_id`, `event_timestamp`);
