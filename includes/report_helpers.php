<?php
/**
 * includes/report_helpers.php — Helper bersama untuk ekspor laporan (PDF / Excel / CSV)
 * Menyeragamkan validasi rentang tanggal & teks keterangan periode/filter di semua format.
 */
defined('KONTIVA_APP') or die('Akses langsung tidak diizinkan.');

/** Format tanggal Indonesia: 2026-12-17 -> "17 Desember 2026" */
function report_date_id(string $ymd): string {
    static $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                     'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return $ymd;
    return (int)$m[3] . ' ' . $bulan[(int)$m[2]] . ' ' . $m[1];
}

/**
 * Validasi from/to dari query string.
 * Jika kosong: pakai rentang data yang benar-benar ada (tanggal event pertama s/d terakhir),
 * agar keterangan periode di laporan tetap jelas walau user tidak memilih tanggal.
 * @return array{from:string,to:string,label:string,all:bool}
 */
function report_resolve_period(PDO $pdo, ?string $from, ?string $to): array {
    $isDate = static fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)
        && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
    $from = $isDate($from) ? $from : '';
    $to   = $isDate($to) ? $to : '';
    $all  = ($from === '' && $to === '');

    if ($from === '' || $to === '') {
        try {
            $row = $pdo->query("SELECT MIN(DATE(event_timestamp)) AS mn, MAX(DATE(event_timestamp)) AS mx FROM counting_events")->fetch();
        } catch (Exception $e) {
            $row = null;
        }
        if ($from === '') $from = !empty($row['mn']) ? (string)$row['mn'] : date('Y-m-d');
        if ($to === '')   $to   = !empty($row['mx']) ? (string)$row['mx'] : date('Y-m-d');
    }
    if ($from > $to) [$from, $to] = [$to, $from];

    $label = ($from === $to)
        ? report_date_id($from)
        : report_date_id($from) . ' s/d ' . report_date_id($to);
    if ($all) $label .= ' (semua data)';

    return ['from' => $from, 'to' => $to, 'label' => $label, 'all' => $all];
}

/** Nama kamera untuk keterangan laporan ("Semua Kamera" bila tidak difilter). */
function report_camera_name(PDO $pdo, ?string $cameraId): string {
    if (!$cameraId || $cameraId === 'all') return 'Semua Kamera';
    try {
        $st = $pdo->prepare("SELECT name FROM cameras WHERE id = ?");
        $st->execute([$cameraId]);
        return (string)($st->fetchColumn() ?: $cameraId);
    } catch (Exception $e) {
        return $cameraId;
    }
}

function report_direction_label(?string $direction): string {
    return match (strtoupper((string)$direction)) {
        'IN'  => 'Masuk saja',
        'OUT' => 'Keluar saja',
        default => 'Masuk & Keluar',
    };
}

/** Potongan nama file berisi periode, mis. "2026-12-01_sd_2026-12-17" atau "2026-12-17". */
function report_filename_period(array $period): string {
    return $period['from'] === $period['to'] ? $period['from'] : $period['from'] . '_sd_' . $period['to'];
}

/** Cegah CSV/formula injection: teks diawali = + - @ dibuka Excel sebagai rumus. */
function report_csv_safe($value) {
    if (is_string($value) && $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) {
        return "'" . $value;
    }
    return $value;
}
