-- ==============================================================================
-- Migration 003: Tambah role 'kasir' (tampil sebagai "Admin")
-- owner     : lihat semua data + monitoring realtime + export PDF
-- kasir     : monitoring realtime + data pengunjung masuk/keluar
-- developer : akses penuh (maintenance)
-- ==============================================================================
ALTER TABLE `users` MODIFY COLUMN `role` ENUM('owner','kasir','developer') NOT NULL DEFAULT 'kasir';
