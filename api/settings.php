<?php
/**
 * API Simpan Pengaturan Sistem & Kustomisasi
 * api/settings.php — Developer only
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
require_role(['owner', 'developer']);
require_once __DIR__ . '/../config/settings.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Metode request tidak diizinkan.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$allowedKeys = [
    'timezone', 'time_format', 'language',
    'restaurant_name', 'restaurant_tagline', 'branch_name',
    'capacity_dine_in', 'daily_target',
    'opening_time', 'closing_time', 'operating_hours_filter', 'auto_operating_hours',
    'store_status', 'detection_sound',
    'logo_scale', 'logo_shape', 'logo_bg'
];

$tzLabels = [
    'Asia/Jakarta'  => 'WIB (Asia/Jakarta)',
    'Asia/Makassar' => 'WITA (Asia/Makassar)',
    'Asia/Jayapura' => 'WIT (Asia/Jayapura)',
    'UTC'           => 'UTC (Standard)',
];

$saved = 0;

/**
 * Hapus berkas logo lama HANYA jika berada di assets/uploads/ (cegah penghapusan file sembarang
 * seperti .env bila nilai restaurant_logo di database dimanipulasi).
 */
function deleteUploadedLogo(?string $logoPath): void {
    if (!$logoPath) return;
    $uploadDir = realpath(__DIR__ . '/../assets/uploads');
    $target = realpath(__DIR__ . '/../assets/uploads/' . basename($logoPath));
    if ($uploadDir && $target && str_starts_with($target, $uploadDir . DIRECTORY_SEPARATOR) && is_file($target)) {
        @unlink($target);
    }
}

// Penanganan Unggah Berkas Logo Restoran
if (!empty($_FILES['restaurant_logo_file']['name'])) {
    $file = $_FILES['restaurant_logo_file'];
    if ($file['error'] === UPLOAD_ERR_OK) {
        $allowedExts = ['png', 'jpg', 'jpeg', 'svg', 'webp'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowedExts) && $file['size'] <= 3 * 1024 * 1024) {
            $uploadDir = __DIR__ . '/../assets/uploads/';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0777, true);
            }
            $filename = 'logo_' . time() . '.' . $ext;
            $destPath = $uploadDir . $filename;
            if (move_uploaded_file($file['tmp_name'], $destPath)) {
                deleteUploadedLogo(getSetting('restaurant_logo'));
                saveSetting('restaurant_logo', 'assets/uploads/' . $filename);
                $saved++;
            }
        }
    }
} elseif (isset($input['remove_logo']) && $input['remove_logo'] === '1') {
    deleteUploadedLogo(getSetting('restaurant_logo'));
    saveSetting('restaurant_logo', '');
    $saved++;
}

foreach ($allowedKeys as $key) {
    if (isset($input[$key])) {
        $val = trim((string)$input[$key]);
        // Nilai yang dicetak mentah ke atribut HTML wajib dari daftar putih
        $enumKeys = [
            'logo_shape' => ['rounded-xl', 'rounded-full'],
            'logo_bg'    => ['white', 'dark', 'transparent'],
        ];
        if (isset($enumKeys[$key]) && !in_array($val, $enumKeys[$key], true)) {
            continue;
        }
        saveSetting($key, $val);
        $saved++;

        // Jika mengubah timezone, otomatis simpan labelnya
        if ($key === 'timezone' && isset($tzLabels[$val])) {
            saveSetting('timezone_label', $tzLabels[$val]);
        }
    }
}

// Log aktivitas sistem
try {
    $pdo = getDBConnection();
    $logStmt = $pdo->prepare("INSERT INTO log_sistem (level, sumber, pesan) VALUES ('INFO', 'system', 'Pengaturan sistem diperbarui')");
    $logStmt->execute();
} catch (Exception $e) {}

echo json_encode([
    'success' => true,
    'message' => 'Pengaturan sistem berhasil disimpan!',
    'saved_count' => $saved,
    'current_time' => date('d M Y, H:i:s'),
    'timezone' => date_default_timezone_get()
]);
