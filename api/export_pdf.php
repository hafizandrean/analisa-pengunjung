<?php
/**
 * api/export_pdf.php — Laporan PDF pengunjung (dompdf)
 * Param: ?from=YYYY-MM-DD&to=YYYY-MM-DD&camera_id=all|<id>
 * Akses: Owner & Tim IT (Admin kasir tidak boleh ekspor laporan)
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['owner', 'developer']);
require_once __DIR__ . '/../vendor/autoload.php';

$user = $_SESSION['user'];
$pdo  = getDBConnection();

// ---- Rentang tanggal (default: bulan berjalan) ----
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = date('Y-m-d');
if ($from > $to) [$from, $to] = [$to, $from];

$cameraId = ($_GET['camera_id'] ?? 'all') !== 'all' ? trim($_GET['camera_id']) : '';
$where  = ["DATE(e.event_timestamp) BETWEEN ? AND ?"];
$params = [$from, $to];
if ($cameraId !== '') {
    $where[]  = "e.camera_id = ?";
    $params[] = $cameraId;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

// ---- Ringkasan ----
$stmt = $pdo->prepare("SELECT
        SUM(e.direction = 'IN')  AS total_in,
        SUM(e.direction = 'OUT') AS total_out,
        COUNT(*)                 AS total_events,
        COUNT(DISTINCT DATE(e.event_timestamp)) AS hari_aktif
    FROM counting_events e $whereSql");
$stmt->execute($params);
$sum = $stmt->fetch() ?: [];
$totalIn  = (int)($sum['total_in'] ?? 0);
$totalOut = (int)($sum['total_out'] ?? 0);
$hariAktif = (int)($sum['hari_aktif'] ?? 0);
$rataHarian = $hariAktif ? round($totalIn / $hariAktif) : 0;

// ---- Rekap per hari ----
$stmt = $pdo->prepare("SELECT DATE(e.event_timestamp) AS tgl,
        SUM(e.direction = 'IN') AS masuk, SUM(e.direction = 'OUT') AS keluar
    FROM counting_events e $whereSql
    GROUP BY DATE(e.event_timestamp) ORDER BY tgl DESC");
$stmt->execute($params);
$perHari = $stmt->fetchAll();

// ---- Jam tersibuk ----
$stmt = $pdo->prepare("SELECT HOUR(e.event_timestamp) AS jam, COUNT(*) AS jumlah
    FROM counting_events e $whereSql AND e.direction = 'IN'
    GROUP BY HOUR(e.event_timestamp) ORDER BY jumlah DESC LIMIT 3");
$stmt->execute($params);
$jamSibuk = $stmt->fetchAll();

$namaKamera = 'Semua Kamera';
if ($cameraId !== '') {
    $c = $pdo->prepare("SELECT name FROM cameras WHERE id = ?");
    $c->execute([$cameraId]);
    $namaKamera = $c->fetchColumn() ?: $cameraId;
}
$restaurantName = getSetting('restaurant_name', 'Ayam Bang Jungko');
$logoPath = __DIR__ . '/../assets/uploads/' . basename(getSetting('restaurant_logo', ''));

$bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
          'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$fmt = fn($d) => (int)substr($d, 8, 2) . ' ' . $bulan[(int)substr($d, 5, 2)] . ' ' . substr($d, 0, 4);

// ---- Warna tema: satu aksen (oranye brand) + netral ----
$accent   = '#E8590C';
$accentBg = '#FFF4EC';
$ink      = '#1F1A17';
$muted    = '#8A7C71';
$line     = '#EDE3D9';

$rows = '';
if (!$perHari) {
    $rows = '<tr><td colspan="4" class="empty">Tidak ada data kunjungan pada rentang tanggal ini.</td></tr>';
}
foreach ($perHari as $h) {
    $tgl = $fmt($h['tgl']);
    $rows .= '<tr>
        <td>' . $tgl . '</td>
        <td class="num">' . number_format((int)$h['masuk'], 0, ',', '.') . '</td>
        <td class="num">' . number_format((int)$h['keluar'], 0, ',', '.') . '</td>
        <td class="num">' . number_format((int)$h['masuk'] - (int)$h['keluar'], 0, ',', '.') . '</td>
    </tr>';
}

$sibuk = '';
foreach ($jamSibuk as $j) {
    $sibuk .= sprintf('%02d.00–%02d.59 (%d kunjungan) &nbsp;·&nbsp; ', $j['jam'], $j['jam'], $j['jumlah']);
}
$sibuk = $sibuk ? rtrim($sibuk, ' &nbsp;·&nbsp; ') : 'Belum ada data.';

$logoHtml = '';
if ($logoPath && is_file($logoPath)) {
    $logoHtml = '<img src="' . $logoPath . '" class="logo" alt="">';
}

$html = '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><style>
    @page { margin: 90px 44px 70px 44px; }
    * { box-sizing: border-box; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: ' . $ink . '; margin: 0; }

    header { position: fixed; top: -62px; left: 0; right: 0; height: 54px;
             border-bottom: 2px solid ' . $accent . '; }
    header .brand { font-size: 13px; font-weight: bold; letter-spacing: .5px; }
    header .brand span { color: ' . $accent . '; }
    header .sub { font-size: 8px; color: ' . $muted . '; margin-top: 2px; letter-spacing: 1.4px; text-transform: uppercase; }
    header .right { position: absolute; right: 0; top: 2px; text-align: right; font-size: 8px; color: ' . $muted . '; }
    .logo { width: 34px; height: 34px; float: left; margin-right: 10px; border-radius: 8px; }

    footer { position: fixed; bottom: -56px; left: 0; right: 0; height: 34px;
             border-top: 1px solid ' . $line . '; font-size: 7.5px; color: ' . $muted . '; padding-top: 6px; }

    h1 { font-size: 19px; margin: 0 0 3px; letter-spacing: -.3px; }
    .lead { font-size: 9.5px; color: ' . $muted . '; margin-bottom: 18px; }

    table.meta { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    table.meta td { padding: 7px 10px; background: ' . $accentBg . '; border-left: 3px solid ' . $accent . ';
                    font-size: 9px; width: 25%; }
    table.meta td.gap { background: transparent; border: 0; width: 6px; padding: 0; }
    table.meta .k { font-size: 7.5px; color: ' . $muted . '; text-transform: uppercase; letter-spacing: .8px; display: block; margin-bottom: 2px; }
    table.meta .v { font-weight: bold; font-size: 11px; }

    table.kpi { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 18px; }
    table.kpi td { width: 25%; padding: 10px 12px; border: 1px solid ' . $line . '; border-radius: 6px; }
    table.kpi .k { font-size: 7.5px; text-transform: uppercase; letter-spacing: .8px; color: ' . $muted . '; }
    table.kpi .v { font-size: 16px; font-weight: bold; margin-top: 3px; }
    table.kpi .u { font-size: 8px; color: ' . $muted . '; }

    h2 { font-size: 10px; text-transform: uppercase; letter-spacing: 1.2px; color: ' . $accent . ';
         margin: 0 0 6px; padding-bottom: 4px; border-bottom: 1px solid ' . $line . '; }
    table.data { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    table.data th { background: ' . $ink . '; color: #fff; font-size: 8px; text-transform: uppercase;
                    letter-spacing: .8px; padding: 7px 8px; text-align: left; }
    table.data td { padding: 6px 8px; border-bottom: 1px solid ' . $line . '; font-size: 9px; }
    table.data tr:nth-child(even) td { background: #FCFAF8; }
    table.data .num { text-align: right; font-weight: bold; }
    table.data .empty { text-align: center; color: ' . $muted . '; padding: 16px; font-style: italic; }

    .note { font-size: 8px; color: ' . $muted . '; line-height: 1.5; background: #FCFAF8;
            border: 1px solid ' . $line . '; border-radius: 6px; padding: 9px 11px; }
    .note b { color: ' . $ink . '; }
    .sign { margin-top: 26px; width: 100%; }
    .sign td { font-size: 8.5px; color: ' . $muted . '; }
    .sign .space { height: 46px; }
    .sign .line { border-top: 1px solid ' . $ink . '; padding-top: 5px; font-weight: bold;
                  color: ' . $ink . '; font-size: 9px; }
</style></head><body>

<header>
    ' . $logoHtml . '
    <div class="brand">' . strtoupper(htmlspecialchars($restaurantName)) . ' <span>· KONTIVA</span></div>
    <div class="sub">Laporan Pengunjung</div>
    <div class="right">Dicetak ' . date('d/m/Y H:i') . ' WIB<br>' . htmlspecialchars($user['full_name'] ?? '') . '</div>
</header>

<footer>
    Data agregat — tidak ada citra/wajah pengunjung yang disimpan (UU PDP No. 27/2022).

</footer>

<h1>Laporan Pengunjung</h1>
<div class="lead">Periode ' . $fmt($from) . ' &ndash; ' . $fmt($to) . '</div>

<table class="meta"><tr>
    <td><span class="k">Kamera</span><span class="v">' . htmlspecialchars($namaKamera) . '</span></td>
    <td class="gap"></td>
    <td><span class="k">Hari Ada Data</span><span class="v">' . $hariAktif . ' hari</span></td>
    <td class="gap"></td>
    <td><span class="k">Total Event</span><span class="v">' . number_format((int)($sum['total_events'] ?? 0), 0, ',', '.') . ' event</span></td>
</tr></table>

<table class="kpi"><tr>
    <td><div class="k">Total Masuk</div><div class="v">' . number_format($totalIn, 0, ',', '.') . '</div><div class="u">pengunjung</div></td>
    <td><div class="k">Total Keluar</div><div class="v">' . number_format($totalOut, 0, ',', '.') . '</div><div class="u">pengunjung</div></td>
    <td><div class="k">Rata-rata Harian</div><div class="v">' . number_format($rataHarian, 0, ',', '.') . '</div><div class="u">masuk/hari</div></td>
    <td><div class="k">Selisih</div><div class="v">' . number_format($totalIn - $totalOut, 0, ',', '.') . '</div><div class="u">masuk &minus; keluar</div></td>
</tr></table>

<h2>Rekap Harian</h2>
<table class="data">
    <thead><tr><th>Tanggal</th><th style="text-align:right">Masuk</th><th style="text-align:right">Keluar</th><th style="text-align:right">Selisih</th></tr></thead>
    <tbody>' . $rows . '</tbody>
</table>

<h2>Jam Tersibuk</h2>
<div class="note">' . $sibuk . '</div>

<h2 style="margin-top:18px">Catatan</h2>
<div class="note">
    <b>Privasi.</b> Sistem hanya menghitung jumlah orang yang melintasi garis virtual pada kamera.
    Tidak ada foto, rekaman, maupun identitas biometrik pengunjung yang disimpan, sebagaimana dimaksud UU PDP No. 27/2022.
</div>

<table class="sign"><tr>
    <td width="60%"></td>
    <td width="40%" align="center">
        Cileunyi, ' . $fmt(date('Y-m-d')) . '<br>Mengetahui,
        <div class="space"></div>
        <div class="line">' . htmlspecialchars($user['full_name'] ?? '') . '</div>
        <div>' . role_label($user['role']) . '</div>
    </td>
</tr></table>

</body></html>';

$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Nomor halaman: dompdf tidak mendukung counter(pages), pakai page_text per halaman
$canvas = $dompdf->getCanvas();
$canvas->page_text(496, 800, 'Halaman {PAGE_NUM} / {PAGE_COUNT}', 'DejaVu Sans', 7.5,
    [0.54, 0.49, 0.44]);

$filename = 'laporan-pengunjung-' . $from . '_' . $to . '.pdf';
$dompdf->stream($filename, ['Attachment' => true]);
exit;
