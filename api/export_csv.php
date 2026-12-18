<?php
/**
 * API Endpoint: /api/export_csv.php
 * Mengunduh berkas CSV dari riwayat penyeberangan pengunjung
 */

define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_login(); // semua role boleh unduh data pengunjung
require_once __DIR__ . '/../includes/report_helpers.php';

try {
    $pdo = getDBConnection();

    $direction = isset($_GET['direction']) ? strtoupper(trim($_GET['direction'])) : null;
    $cameraId = isset($_GET['camera_id']) && $_GET['camera_id'] !== 'all' ? trim($_GET['camera_id']) : null;

    $search = isset($_GET['search']) ? trim($_GET['search']) : null;

    $where = [];
    $params = [];

    if ($direction && in_array($direction, ['IN', 'OUT'])) {
        $where[] = "e.direction = ?";
        $params[] = $direction;
    }

    if ($cameraId) {
        $where[] = "e.camera_id = ?";
        $params[] = $cameraId;
    }

    // Periode laporan (selalu tercantum di berkas, walau tanggal tidak dipilih)
    $period = report_resolve_period($pdo, $_GET['from'] ?? null, $_GET['to'] ?? null);
    $where[] = "DATE(e.event_timestamp) BETWEEN ? AND ?";
    $params[] = $period['from'];
    $params[] = $period['to'];

    if ($search) {
        $castType = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? 'TEXT' : 'CHAR';
        $where[] = "(e.direction LIKE ? OR c.name LIKE ? OR CAST(e.track_id AS {$castType}) LIKE ?)";
        $term = "%$search%";
        $params[] = $term;
        $params[] = $term;
        $params[] = $term;
    }

    $whereSql = count($where) > 0 ? "WHERE " . implode(" AND ", $where) : "";

    $sql = "SELECT e.event_timestamp, c.name as camera_name, e.direction, e.count_value, e.track_id, e.confidence, e.source_mode 
            FROM counting_events e 
            LEFT JOIN cameras c ON e.camera_id = c.id 
            $whereSql 
            ORDER BY e.event_timestamp DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $filename = "riwayat_pengunjung_" . report_filename_period($period) . ".csv";

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    // Output BOM untuk kompatibilitas Excel Windows
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // Keterangan periode & filter di bagian atas berkas
    $restaurantName = getSetting('restaurant_name', 'Ayam Bang Jungko');
    fputcsv($output, ['Laporan Riwayat Pengunjung - ' . $restaurantName], ',', '"', '');
    fputcsv($output, ['Periode Data', $period['label']], ',', '"', '');
    fputcsv($output, ['Kamera', report_csv_safe(report_camera_name($pdo, $cameraId))], ',', '"', '');
    fputcsv($output, ['Arah', report_direction_label($direction)], ',', '"', '');
    if ($search) fputcsv($output, ['Kata Kunci', report_csv_safe($search)], ',', '"', '');
    fputcsv($output, ['Jumlah Data', count($rows) . ' penyeberangan'], ',', '"', '');
    fputcsv($output, ['Diekspor', date('d/m/Y H:i') . ' WIB'], ',', '"', '');
    fputcsv($output, [], ',', '"', '');

    // Header baris CSV
    fputcsv($output, ['Waktu Kunjungan (WIB)', 'Nama CCTV / Lokasi', 'Arah (IN/OUT)', 'Jumlah', 'ID Tamu', 'Akurasi AI', 'Mode Sumber'], ',', '"', '');

    foreach ($rows as $row) {
        fputcsv($output, [
            $row['event_timestamp'],
            report_csv_safe($row['camera_name'] ?: 'Kamera CCTV'),
            $row['direction'],
            $row['count_value'],
            $row['track_id'],
            $row['confidence'],
            $row['source_mode']
        ], ',', '"', '');
    }

    fclose($output);
    exit;

} catch (Exception $e) {
    http_response_code(500);
    echo "Gagal membuat berkas CSV: " . $e->getMessage();
}
