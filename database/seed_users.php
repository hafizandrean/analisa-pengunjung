<?php
/**
 * database/seed_users.php — Seed Akun Awal (Developer & Owner)
 * Jalankan: php database/seed_users.php
 * Hanya untuk development. JANGAN jalankan di produksi kecuali sengaja.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only.'); }

define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';

function cliLog(string $msg, string $type = 'INFO'): void {
    $c = ['INFO'=>"\033[36m",'OK'=>"\033[32m",'WARN'=>"\033[33m",'ERROR'=>"\033[31m",'RESET'=>"\033[0m"];
    echo ($c[$type]??'') . "[{$type}] " . $c['RESET'] . $msg . PHP_EOL;
}

cliLog("KONTIVA — Seed Pengguna Awal", 'INFO');

try {
    $pdo = getDBConnection();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $isSqlite = ($driver === 'sqlite');

    // Ambil kredensial dari .env atau gunakan default
    $devEmail    = getenv('SEED_DEV_EMAIL')    ?: 'dev@kontiva.local';
    $devUsername = getenv('SEED_DEV_USERNAME') ?: 'developer';
    $devPassword = getenv('SEED_DEV_PASSWORD') ?: 'Dev@2024!';
    $devName     = getenv('SEED_DEV_NAME')     ?: 'Developer KONTIVA';

    $ownerEmail    = getenv('SEED_OWNER_EMAIL')    ?: 'owner@ayambangjungko.com';
    $ownerUsername = getenv('SEED_OWNER_USERNAME') ?: 'owner';
    $ownerPassword = getenv('SEED_OWNER_PASSWORD') ?: 'Owner@2024!';
    $ownerName     = getenv('SEED_OWNER_NAME')     ?: 'Pemilik Ayam Bang Jungko';

    $devHash   = password_hash($devPassword,   PASSWORD_BCRYPT);
    $ownerHash = password_hash($ownerPassword, PASSWORD_BCRYPT);

    $insertIgnore = $isSqlite ? "INSERT OR IGNORE" : "INSERT IGNORE";

    $stmt = $pdo->prepare("$insertIgnore INTO users
        (id, email, username, password_hash, full_name, nama_lengkap, role, is_active)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1)");

    // Akun Developer
    $stmt->execute(['usr-dev-001', $devEmail, $devUsername, $devHash, $devName, $devName, 'developer']);
    $affDev = $stmt->rowCount();

    // Akun Owner
    $stmt->execute(['usr-own-001', $ownerEmail, $ownerUsername, $ownerHash, $ownerName, $ownerName, 'owner']);
    $affOwn = $stmt->rowCount();

    // Migrasi akun lama 'manager' → 'developer'
    if ($isSqlite) {
        $pdo->exec("UPDATE users SET role = 'developer' WHERE role = 'manager'");
        $pdo->exec("UPDATE users SET username = SUBSTR(email, 1, INSTR(email, '@') - 1) WHERE username IS NULL OR username = ''");
        $pdo->exec("UPDATE users SET nama_lengkap = full_name WHERE nama_lengkap IS NULL OR nama_lengkap = ''");
    } else {
        $pdo->exec("UPDATE users SET role = 'developer' WHERE role = 'manager'");
        $pdo->exec("UPDATE users SET username = SUBSTRING_INDEX(email, '@', 1) WHERE username IS NULL OR username = ''");
        $pdo->exec("UPDATE users SET nama_lengkap = full_name WHERE nama_lengkap IS NULL OR nama_lengkap = ''");
    }

    cliLog("", 'INFO');
    cliLog("=== AKUN BERHASIL DIBUAT ===", 'OK');
    cliLog("", 'INFO');
    if ($affDev > 0) {
        cliLog("👨‍💻 DEVELOPER", 'OK');
        cliLog("   Email   : {$devEmail}", 'INFO');
        cliLog("   Username: {$devUsername}", 'INFO');
        cliLog("   Password: {$devPassword}", 'WARN');
        cliLog("   Role    : developer", 'INFO');
    } else {
        cliLog("Developer ({$devEmail}) sudah ada, dilewati.", 'WARN');
    }
    cliLog("", 'INFO');
    if ($affOwn > 0) {
        cliLog("👑 OWNER", 'OK');
        cliLog("   Email   : {$ownerEmail}", 'INFO');
        cliLog("   Username: {$ownerUsername}", 'INFO');
        cliLog("   Password: {$ownerPassword}", 'WARN');
        cliLog("   Role    : owner", 'INFO');
    } else {
        cliLog("Owner ({$ownerEmail}) sudah ada, dilewati.", 'WARN');
    }
    cliLog("", 'INFO');
    cliLog("CATATAN: Ganti password setelah login pertama!", 'WARN');
    cliLog("Selesai!", 'OK');

} catch (Exception $e) {
    cliLog("Error: " . $e->getMessage(), 'ERROR');
    exit(1);
}
