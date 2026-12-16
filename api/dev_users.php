<?php
/**
 * api/dev_users.php — Kelola akun pengguna (Developer only)
 * Aksi: list, create_user, toggle_active, change_role, reset_password
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
$currentDev = require_role('developer');

/** Password sementara untuk akun baru / reset: huruf + angka, ≥ 8 karakter. */
function temp_password(): string {
    return 'Tmp' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4)) . rand(10, 99) . '!';
}

try {
    $pdo    = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        $users = $pdo->query(
            "SELECT id, email, username, full_name, nama_lengkap, role, is_active, created_at, last_login
             FROM users ORDER BY created_at ASC"
        )->fetchAll();
        json_response(['ok' => true, 'data' => $users]);
    }

    if ($method === 'POST') {
        // Validasi CSRF via header
        validate_csrf();

        $input  = json_decode(file_get_contents('php://input'), true) ?? [];
        $action = $input['action'] ?? '';

        // Buat akun baru (halaman daftar publik sudah ditutup)
        if ($action === 'create_user') {
            $email = strtolower(trim($input['email'] ?? ''));
            $name  = trim($input['full_name'] ?? '');
            $role  = $input['role'] ?? 'kasir';

            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                json_response(['ok' => false, 'error' => 'Email tidak valid'], 400);
            }
            if (!in_array($role, ['owner', 'kasir', 'developer'], true)) {
                json_response(['ok' => false, 'error' => 'Role tidak valid'], 400);
            }
            $cek = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $cek->execute([$email]);
            if ((int)$cek->fetchColumn() > 0) {
                json_response(['ok' => false, 'error' => 'Email sudah terdaftar'], 409);
            }

            $tempPass = temp_password();
            $pdo->prepare('INSERT INTO users (id, email, password_hash, full_name, role) VALUES (?, ?, ?, ?, ?)')
                ->execute(['usr-' . bin2hex(random_bytes(6)), $email,
                           password_hash($tempPass, PASSWORD_BCRYPT), mb_substr($name, 0, 100), $role]);

            try {
                $pdo->prepare("INSERT INTO log_sistem (level, sumber, pesan) VALUES ('INFO', 'auth', ?)")
                    ->execute(["Akun dibuat oleh {$currentDev['email']}: {$email} ({$role})"]);
            } catch (Exception $e) {}

            json_response([
                'ok'   => true,
                'data' => ['temp_password' => $tempPass],
                'message' => 'Akun dibuat. Salin password sementara sekarang.',
            ]);
        }

        $userId = $input['user_id'] ?? '';

        if (!$userId) json_response(['ok' => false, 'error' => 'user_id wajib diisi'], 400);

        // Ambil user target
        $targetStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $targetStmt->execute([$userId]);
        $target = $targetStmt->fetch();
        if (!$target) json_response(['ok' => false, 'error' => 'Pengguna tidak ditemukan'], 404);

        if ($action === 'toggle_active') {
            // Developer tidak boleh nonaktifkan dirinya sendiri
            if ($userId === $currentDev['id']) {
                json_response(['ok' => false, 'error' => 'Tidak dapat menonaktifkan akun sendiri'], 403);
            }
            $newActive = $target['is_active'] ? 0 : 1;
            $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?")->execute([$newActive, $userId]);
            json_response(['ok' => true, 'data' => ['is_active' => $newActive],
                           'message' => $newActive ? 'Akun diaktifkan' : 'Akun dinonaktifkan']);
        }

        if ($action === 'change_role') {
            // Developer tidak boleh mengubah role dirinya sendiri
            if ($userId === $currentDev['id']) {
                json_response(['ok' => false, 'error' => 'Tidak dapat mengubah role akun sendiri'], 403);
            }
            $newRole = $input['role'] ?? '';
            if (!in_array($newRole, ['owner', 'kasir', 'developer'], true)) {
                json_response(['ok' => false, 'error' => 'Role tidak valid'], 400);
            }
            $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$newRole, $userId]);
            json_response(['ok' => true, 'message' => 'Role berhasil diubah ke ' . role_label($newRole)]);
        }

        if ($action === 'reset_password') {
            // Generate temp password
            $tempPass = temp_password();
            $hash     = password_hash($tempPass, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hash, $userId]);

            // Log
            try {
                $pdo->prepare("INSERT INTO log_sistem (level, sumber, pesan) VALUES ('INFO', 'auth', ?)")
                    ->execute(["Password direset untuk user: " . ($target['username'] ?? $target['email'])]);
            } catch(Exception $e) {}

            json_response([
                'ok'   => true,
                'data' => ['temp_password' => $tempPass],
                'message' => 'Password sementara berhasil dibuat. Tampilkan sekali kepada pengguna.'
            ]);
        }

        json_response(['ok' => false, 'error' => 'Aksi tidak dikenal'], 400);
    }

    json_response(['ok' => false, 'error' => 'Method tidak diizinkan'], 405);
} catch (Exception $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 500);
}
