<?php
/**
 * router.php — Security Router untuk PHP Built-in Server
 * Jalankan dengan: php -S localhost:8000 router.php
 *
 * Menolak (403) akses langsung ke file/folder sensitif:
 * .env, config/, database/, includes/, docs/, samples/, vision/, *.sql, *.log, README.md
 * Request lain diteruskan normal.
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Normalisasi: hilangkan trailing slash ganda, path traversal
$uri = preg_replace('#/+#', '/', $uri);

// Daftar pola path yang diblokir (regex)
$blockedPatterns = [
    '#^/\.env#i',                    // .env, .env.example, .env.local, dll.
    '#^/\.git#i',                    // .git
    '#^/config(/|$)#i',             // config/
    '#^/database(/|$)#i',           // database/
    '#^/includes(/|$)#i',           // includes/
    '#^/docs(/|$)#i',               // docs/
    '#^/samples(/|$)#i',            // samples/
    '#^/vision(/|$)#i',             // vision/
    '#^/vendor(/|$)#i',             // vendor/ (Composer)
    '#^/tests(/|$)#i',              // tests/
    '#\.(sql|log|sqlite|md|py|yaml|yml|txt|sh|bat|ini|cfg|lock)$#i', // File sensitif by extension
    '#composer\.(json|lock)$#i',    // Composer files
    '#^/README#i',                  // README
];

foreach ($blockedPatterns as $pattern) {
    if (preg_match($pattern, $uri)) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>403 Akses Ditolak</title>'
            . '<style>body{font-family:system-ui,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#FFF8F0;}'
            . '.box{text-align:center;padding:2rem;background:#fff;border-radius:16px;border:1px solid #F0E2D2;box-shadow:0 2px 16px rgba(0,0,0,.06);}'
            . 'h1{color:#E8590C;font-size:3rem;margin:0}p{color:#6B5E55;font-size:.9rem}</style></head>'
            . '<body><div class="box"><h1>403</h1><p><strong>Akses Ditolak</strong><br>File ini tidak dapat diakses langsung.</p></div></body></html>';
        exit;
    }
}

// Jika file statis yang aman ada di filesystem, sajikan langsung
$filePath = __DIR__ . $uri;
if ($uri !== '/' && file_exists($filePath) && is_file($filePath)) {
    // Biarkan built-in server menangani file statis (assets, CSS, JS, images)
    return false;
}

// Fallback: path tanpa berkas tujuan -> halaman 404 bergaya sama dengan 403
if (!file_exists($filePath)) {
    include __DIR__ . '/404.php';
    exit;
}

// Sisanya (index direktori, dsb.) diteruskan ke PHP built-in server
return false;
