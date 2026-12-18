<?php
/**
 * includes/auth.php — RBAC, Session Security, CSRF, Rate Limiting
 * Sistem KONTIVA — Ayam Bang Jungko
 *
 * Fungsi utama:
 *   require_login()          — pastikan user sudah login
 *   require_role($role)      — pastikan user punya role tertentu
 *   e($str)                  — escape HTML (anti-XSS)
 *   csrf_token()             — generate/return token CSRF per sesi
 *   validate_csrf()          — validasi token CSRF dari POST
 *   csrf_field()             — output hidden input CSRF
 *   check_rate_limit()       — cek apakah login di-blokir sementara
 *   record_login_attempt()   — catat upaya login
 */

defined('KONTIVA_APP') or die('Akses langsung tidak diizinkan.');

require_once __DIR__ . '/resto_link.php';
require_once __DIR__ . '/tapo_cloud.php';

// Session hardening — harus dipanggil SEBELUM session_start()
function kontiva_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;

    // Cookie params sebelum session_start
    $lifetime = (int)(getenv('SESSION_LIFETIME') ?: 7200); // 2 jam default
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0, // session cookie (expire saat browser tutup)
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', (string)$lifetime);

    session_start();

    // Regenerate session ID jika session baru atau setelah login (dipanggil di login)
    // Cek idle timeout
    if (isset($_SESSION['_last_activity'])) {
        if (time() - $_SESSION['_last_activity'] > $lifetime) {
            // Session expired: hancurkan dan redirect
            session_unset();
            session_destroy();
            session_start();
            if (is_api_request()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Sesi habis, silakan login kembali.']);
                exit;
            }
            header('Location: /login.php?pesan=sesi_habis');
            exit;
        }
    }
    $_SESSION['_last_activity'] = time();
}

// ---- Helper: apakah request ini AJAX/API? ----
function is_api_request(): bool {
    return (
        (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')
        || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
    );
}

// ---- require_login(): pastikan user sudah login ----
function require_login(): array {
    kontiva_session_start();

    if (!isset($_SESSION['user']) || empty($_SESSION['user']['id'])) {
        if (is_api_request()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Belum login. Silakan autentikasi terlebih dahulu.']);
            exit;
        }
        // Simpan URL tujuan untuk redirect setelah login
        $redirect = urlencode($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: /login.php?redirect=' . $redirect);
        exit;
    }

    // Server: catat IP publik pengguna (iPad kasir di Wi-Fi restoran) untuk menemukan kamera restoran
    resto_note_client_ip();

    return $_SESSION['user'];
}

// ---- Label role untuk tampilan UI ----
function role_label(string $role): string {
    return ['owner' => 'Owner', 'kasir' => 'Admin', 'developer' => 'Tim IT'][$role] ?? ucfirst($role);
}

// ---- require_role($role): pastikan user punya salah satu role yang diizinkan ----
function require_role(string|array $roles): array {
    $user = require_login();
    $roles = (array)$roles;

    if (!in_array($user['role'], $roles, true)) {
        if (is_api_request()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Akses ditolak. Role tidak sesuai.']);
            exit;
        }
        // Halaman 403
        http_response_code(403);
        include __DIR__ . '/../403.php';
        exit;
    }

    return $user;
}

// ---- require_cv_api_key(): untuk endpoint yang dipanggil Python CV ----
function require_cv_api_key(): void {
    $expectedKey = getenv('CV_API_KEY') ?: '';
    $providedKey = $_SERVER['HTTP_X_API_KEY'] ?? '';

    if (empty($expectedKey) || !hash_equals($expectedKey, $providedKey)) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'API key tidak valid.']);
        exit;
    }
}

// ---- e(): escape HTML untuk output (anti-XSS) ----
function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ---- CSRF: generate token per sesi ----
function csrf_token(): string {
    kontiva_session_start();
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

// ---- CSRF: output hidden input field ----
function csrf_field(): string {
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

// ---- CSRF: validasi token dari POST ----
function validate_csrf(): bool {
    kontiva_session_start();
    $token = $_POST['_csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = $_SESSION['_csrf_token'] ?? '';

    if (empty($expected) || !hash_equals($expected, $token)) {
        if (is_api_request()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Token CSRF tidak valid.']);
            exit;
        }
        http_response_code(403);
        die('Token keamanan tidak valid. Silakan muat ulang halaman.');
    }

    // Rotate token setelah validasi (pencegahan replay).
    // Token baru dikirim di header agar klien AJAX bisa memakainya tanpa reload halaman.
    $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    if (!headers_sent()) header('X-CSRF-Token: ' . $_SESSION['_csrf_token']);
    return true;
}

// ---- Rate Limiting: cek apakah login di-blokir ----
function check_rate_limit(string $username, string $ip): bool {
    // Coba via DB; jika gagal, lanjutkan (fail open tapi log)
    try {
        require_once __DIR__ . '/../config/database.php';
        $pdo = getDBConnection();

        $windowMinutes = 10;
        $maxAttempts   = 5;
        $window = date('Y-m-d H:i:s', time() - $windowMinutes * 60);

        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE (username = ? OR ip_address = ?)
               AND success = 0
               AND attempted_at > ?"
        );
        $stmt->execute([$username, $ip, $window]);
        $count = (int)$stmt->fetchColumn();

        return $count >= $maxAttempts;
    } catch (Exception $e) {
        error_log('[KONTIVA] check_rate_limit error: ' . $e->getMessage());
        return false; // fail-open
    }
}

// ---- Record login attempt ----
function record_login_attempt(string $username, string $ip, bool $success): void {
    try {
        require_once __DIR__ . '/../config/database.php';
        $pdo = getDBConnection();

        $stmt = $pdo->prepare(
            "INSERT INTO login_attempts (username, ip_address, attempted_at, success) VALUES (?, ?, NOW(), ?)"
        );
        $stmt->execute([$username, $ip, $success ? 1 : 0]);
    } catch (Exception $e) {
        error_log('[KONTIVA] record_login_attempt error: ' . $e->getMessage());
    }
}

// ---- Helper: validasi tujuan redirect setelah login (cegah open redirect) ----
// Hanya path lokal seperti "index.php", "/cameras.php" atau "/cameras.php?id=cam-1".
// Menolak "//domain.com/x.php", "https://...", backslash, dan path traversal.
function safe_redirect_target(?string $target, string $fallback): string {
    $target = (string)$target;
    if ($target === '' || strlen($target) > 300) return $fallback;
    if (!preg_match('#^/?[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)*\.php(?:\?[A-Za-z0-9_\-=&%.]*)?$#', $target)) {
        return $fallback;
    }
    return $target;
}

// ---- Helper: dapatkan IP klien ----
function get_client_ip(): string {
    $keys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
    foreach ($keys as $k) {
        if (!empty($_SERVER[$k])) {
            $ip = trim(explode(',', $_SERVER[$k])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '0.0.0.0';
}

// ---- Helper: JSON response ----
function json_response(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
