<?php
/**
 * database/migrate.php — CLI Migration Runner
 * Jalankan: php database/migrate.php
 *
 * Menjalankan semua migration SQL secara idempotent.
 * Mendukung MySQL (dari .env) dan SQLite sebagai fallback.
 */

// Guard: hanya dijalankan via CLI
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Hanya bisa dijalankan via CLI.');
}

// Load .env dari root project
$root = dirname(__DIR__);
$envFile = $root . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        if (strpos($line, '=') !== false) {
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v, " \t\n\r\0\x0B\"'");
            putenv("$k=$v");
            $_ENV[$k] = $v;
        }
    }
}

$driver   = getenv('DB_DRIVER') ?: 'sqlite';
$host     = getenv('DB_HOST') ?: '127.0.0.1';
$port     = getenv('DB_PORT') ?: '3306';
$dbname   = getenv('DB_NAME') ?: 'analisa_pengunjung';
$user     = getenv('DB_USER') ?: 'root';
$pass     = getenv('DB_PASS') ?: '';

function cliLog(string $msg, string $type = 'INFO'): void {
    $colors = ['INFO' => "\033[36m", 'OK' => "\033[32m", 'WARN' => "\033[33m", 'ERROR' => "\033[31m", 'RESET' => "\033[0m"];
    $color  = $colors[$type] ?? $colors['INFO'];
    echo $color . "[{$type}] " . $colors['RESET'] . $msg . PHP_EOL;
}

cliLog("KONTIVA — Migration Runner", 'INFO');
cliLog("Driver: {$driver}", 'INFO');

// Koneksi PDO
try {
    if ($driver === 'mysql') {
        $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // Set timezone connection MySQL
        $pdo->exec("SET time_zone = '+07:00'");
        cliLog("Terhubung ke MySQL: {$host}:{$port}/{$dbname}", 'OK');
    } else {
        $sqlitePath = $root . '/database/analisa_pengunjung.sqlite';
        $pdo = new PDO("sqlite:{$sqlitePath}", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("PRAGMA foreign_keys = ON;");
        cliLog("Terhubung ke SQLite: {$sqlitePath}", 'OK');
    }
} catch (PDOException $e) {
    cliLog("Gagal koneksi DB: " . $e->getMessage(), 'ERROR');
    exit(1);
}

// Jalankan migration files
$migrationDir = __DIR__ . '/migrations';
$files = glob($migrationDir . '/*.sql');
sort($files);

if (empty($files)) {
    cliLog("Tidak ada file migration ditemukan di {$migrationDir}", 'WARN');
    exit(0);
}

foreach ($files as $file) {
    $filename = basename($file);
    cliLog("Menjalankan: {$filename}", 'INFO');

    $sql = file_get_contents($file);

    if ($driver === 'sqlite') {
        // Konversi sintaks MySQL ke SQLite
        $sql = convertMysqlToSqlite($sql);
    }

    // Split per statement (pisahkan berdasarkan semicolon di akhir baris)
    $statements = array_filter(
        array_map('trim', preg_split('/;\s*\n/', $sql)),
        fn($s) => $s !== '' && !str_starts_with(trim($s), '--')
    );

    $ok = 0;
    $skip = 0;
    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if (empty($stmt) || str_starts_with($stmt, '--')) continue;
        try {
            $pdo->exec($stmt . ';');
            $ok++;
        } catch (PDOException $e) {
            $msg = $e->getMessage();
            // Abaikan "duplicate column" dan "already exists" (idempotent)
            if (
                stripos($msg, 'Duplicate column') !== false ||
                stripos($msg, 'already exists') !== false ||
                stripos($msg, 'SQLSTATE[42S21]') !== false // MySQL duplicate column
            ) {
                $skip++;
            } else {
                cliLog("  Error statement: " . substr($stmt, 0, 100) . "...", 'WARN');
                cliLog("  Pesan: " . $msg, 'WARN');
                $skip++;
            }
        }
    }

    cliLog("  ✔ Selesai: {$ok} statement berhasil, {$skip} dilewati", 'OK');
}

cliLog("Migration selesai!", 'OK');

// ---- Helper: konversi sintaks MySQL → SQLite ----
function convertMysqlToSqlite(string $sql): string {
    // Hapus AUTO_INCREMENT → AUTOINCREMENT (tapi SQLite hanya untuk INTEGER PRIMARY KEY)
    $sql = str_ireplace('AUTO_INCREMENT', 'AUTOINCREMENT', $sql);
    // Hapus ENGINE, CHARSET, COLLATE
    $sql = preg_replace('/ENGINE\s*=\s*\w+/i', '', $sql);
    $sql = preg_replace('/DEFAULT\s+CHARSET\s*=\s*\w+/i', '', $sql);
    $sql = preg_replace('/COLLATE\s*=?\s*[\w_]+/i', '', $sql);
    $sql = preg_replace('/CHARACTER\s+SET\s+[\w_]+/i', '', $sql);
    // Hapus ADD COLUMN IF NOT EXISTS (SQLite 3.37+ support, tapi fallback)
    $sql = preg_replace('/ALTER TABLE\s+`?(\w+)`?\s+ADD COLUMN IF NOT EXISTS/i', 'ALTER TABLE $1 ADD COLUMN', $sql);
    // Hapus CREATE INDEX IF NOT EXISTS (SQLite support)
    // Hapus ENUM → TEXT
    $sql = preg_replace("/ENUM\([^)]+\)/i", "TEXT", $sql);
    // Hapus TINYINT(1) → INTEGER
    $sql = str_ireplace('TINYINT(1)', 'INTEGER', $sql);
    // Hapus size dari VARCHAR
    $sql = preg_replace('/VARCHAR\(\d+\)/i', 'TEXT', $sql);
    // ON UPDATE CURRENT_TIMESTAMP tidak didukung SQLite
    $sql = preg_replace('/ON UPDATE CURRENT_TIMESTAMP/i', '', $sql);
    // INSERT IGNORE → INSERT OR IGNORE
    $sql = str_ireplace('INSERT IGNORE', 'INSERT OR IGNORE', $sql);
    // ON DUPLICATE KEY UPDATE → OR REPLACE
    $sql = preg_replace('/ON DUPLICATE KEY UPDATE[^;]+/i', '', $sql);
    // Hapus INDEX dalam CREATE TABLE (SQLite tidak support inline index)
    $sql = preg_replace('/,\s*INDEX\s+`?\w+`?\s*\([^)]+\)/i', '', $sql);
    return $sql;
}
