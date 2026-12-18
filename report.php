<?php
/**
 * report.php — Unduh Laporan dengan filter (periode tanggal, kamera, arah, format)
 * Owner & Tim IT. Laporan yang diunduh selalu mencantumkan periode datanya.
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_role(['owner', 'developer']);
require_once __DIR__ . '/includes/report_helpers.php';

$pdo = getDBConnection();

// ---- Pratinjau jumlah data (dipanggil via fetch saat filter berubah) ----
if (isset($_GET['preview'])) {
    header('Content-Type: application/json; charset=utf-8');
    $period = report_resolve_period($pdo, $_GET['from'] ?? null, $_GET['to'] ?? null);
    $cameraId = ($_GET['camera_id'] ?? 'all') !== 'all' ? trim((string)$_GET['camera_id']) : '';
    $direction = strtoupper(trim((string)($_GET['direction'] ?? '')));

    $where = ["DATE(event_timestamp) BETWEEN ? AND ?"];
    $params = [$period['from'], $period['to']];
    if ($cameraId !== '') { $where[] = "camera_id = ?"; $params[] = $cameraId; }
    if (in_array($direction, ['IN', 'OUT'], true)) { $where[] = "direction = ?"; $params[] = $direction; }

    $st = $pdo->prepare("SELECT
            COUNT(*) AS total_rows,
            COALESCE(SUM(CASE WHEN direction = 'IN'  THEN count_value ELSE 0 END), 0) AS total_in,
            COALESCE(SUM(CASE WHEN direction = 'OUT' THEN count_value ELSE 0 END), 0) AS total_out,
            COUNT(DISTINCT DATE(event_timestamp)) AS active_days
        FROM counting_events WHERE " . implode(' AND ', $where));
    $st->execute($params);
    $r = $st->fetch() ?: [];

    json_response([
        'ok' => true,
        'period' => $period,
        'days' => (int)((strtotime($period['to']) - strtotime($period['from'])) / 86400) + 1,
        'camera' => report_camera_name($pdo, $cameraId ?: null),
        'direction' => report_direction_label($direction),
        'total_rows' => (int)($r['total_rows'] ?? 0),
        'total_in' => (int)($r['total_in'] ?? 0),
        'total_out' => (int)($r['total_out'] ?? 0),
        'active_days' => (int)($r['active_days'] ?? 0),
    ]);
}

$cameras = $pdo->query("SELECT id, name FROM cameras ORDER BY created_at ASC")->fetchAll();
$range = $pdo->query("SELECT MIN(DATE(event_timestamp)) AS mn, MAX(DATE(event_timestamp)) AS mx FROM counting_events")->fetch() ?: [];

$today = date('Y-m-d');
$presets = [
    'today'      => ['Hari ini',        $today, $today],
    'yesterday'  => ['Kemarin',         date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    'last7'      => ['7 hari terakhir', date('Y-m-d', strtotime('-6 days')), $today],
    'this_month' => ['Bulan ini',       date('Y-m-01'), $today],
    'last_month' => ['Bulan lalu',      date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'all'        => ['Semua data',      '', ''],
];

$pageTitle = 'Unduh Laporan';
include __DIR__ . '/includes/header.php';
?>

<div class="k-page-header">
    <div>
        <div class="k-page-header__eyebrow">Laporan pengunjung</div>
        <h1 class="k-page-header__title">Unduh Laporan</h1>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
    <!-- Filter -->
    <form id="reportForm" class="k-panel lg:col-span-2" onsubmit="event.preventDefault(); downloadReport();">
        <div class="k-panel__head"><span class="k-panel__title">1. Pilih periode tanggal</span></div>
        <div class="k-panel__body space-y-3">
            <div class="flex flex-wrap gap-2" id="presetBtns">
                <?php foreach ($presets as $key => [$label, $pFrom, $pTo]): ?>
                    <button type="button" class="k-btn k-btn--ghost k-btn--sm preset-btn" data-preset="<?= e($key) ?>"
                            data-from="<?= e($pFrom) ?>" data-to="<?= e($pTo) ?>"><?= e($label) ?></button>
                <?php endforeach; ?>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="k-label" for="rFrom">Dari tanggal</label>
                    <input type="date" id="rFrom" class="k-input" value="<?= e(date('Y-m-01')) ?>" max="<?= e($today) ?>">
                </div>
                <div>
                    <label class="k-label" for="rTo">Sampai tanggal</label>
                    <input type="date" id="rTo" class="k-input" value="<?= e($today) ?>" max="<?= e($today) ?>">
                </div>
            </div>
            <?php if (!empty($range['mn'])): ?>
                <p class="text-xs" style="color:var(--k-text-muted)">
                    Data tersedia dari <strong><?= e(report_date_id((string)$range['mn'])) ?></strong>
                    sampai <strong><?= e(report_date_id((string)$range['mx'])) ?></strong>.
                </p>
            <?php endif; ?>
        </div>

        <div class="k-panel__head" style="border-top:1px solid var(--k-border)"><span class="k-panel__title">2. Filter data (opsional)</span></div>
        <div class="k-panel__body grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div>
                <label class="k-label" for="rCam">Kamera</label>
                <select id="rCam" class="k-input">
                    <option value="all">Semua Kamera</option>
                    <?php foreach ($cameras as $cam): ?>
                        <option value="<?= e((string)$cam['id']) ?>"><?= e((string)$cam['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="k-label" for="rDir">Arah</label>
                <select id="rDir" class="k-input">
                    <option value="">Masuk &amp; Keluar</option>
                    <option value="IN">Masuk saja</option>
                    <option value="OUT">Keluar saja</option>
                </select>
                <p class="text-[11px] mt-1" id="dirNote" style="color:var(--k-text-faint)">Laporan PDF selalu merangkum masuk &amp; keluar.</p>
            </div>
        </div>

        <div class="k-panel__head" style="border-top:1px solid var(--k-border)"><span class="k-panel__title">3. Pilih format</span></div>
        <div class="k-panel__body grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <?php foreach ([
                'pdf'   => ['PDF', 'Ringkasan & rekap harian, siap cetak'],
                'excel' => ['Excel (.xls)', 'Daftar lengkap setiap orang lewat'],
                'csv'   => ['CSV', 'Data mentah untuk diolah'],
            ] as $fmt => [$fmtLabel, $fmtDesc]): ?>
                <label class="block p-3 rounded-xl border cursor-pointer format-opt" style="border-color:var(--k-border)">
                    <input type="radio" name="format" value="<?= $fmt ?>" <?= $fmt === 'pdf' ? 'checked' : '' ?> class="mr-1.5">
                    <span class="text-sm font-semibold"><?= e($fmtLabel) ?></span>
                    <div class="text-[11px] mt-1" style="color:var(--k-text-muted)"><?= e($fmtDesc) ?></div>
                </label>
            <?php endforeach; ?>
        </div>
    </form>

    <!-- Pratinjau -->
    <div class="k-panel" style="align-self:start">
        <div class="k-panel__head"><span class="k-panel__title">Isi laporan</span></div>
        <div class="k-panel__body space-y-2 text-sm">
            <div>
                <div class="k-label" style="margin:0">Periode data</div>
                <div class="font-semibold" id="pvPeriod">—</div>
                <div class="text-xs" style="color:var(--k-text-muted)" id="pvDays"></div>
            </div>
            <div class="flex justify-between"><span style="color:var(--k-text-muted)">Kamera</span><span id="pvCam" class="font-medium">—</span></div>
            <div class="flex justify-between"><span style="color:var(--k-text-muted)">Arah</span><span id="pvDir" class="font-medium">—</span></div>
            <div class="flex justify-between"><span style="color:var(--k-text-muted)">Pengunjung masuk</span><span id="pvIn" class="font-semibold">—</span></div>
            <div class="flex justify-between"><span style="color:var(--k-text-muted)">Keluar</span><span id="pvOut" class="font-semibold">—</span></div>
            <div class="flex justify-between"><span style="color:var(--k-text-muted)">Jumlah baris data</span><span id="pvRows" class="font-semibold">—</span></div>
            <div id="pvEmpty" class="hidden text-xs p-2 rounded-lg" style="background:#fef3c7;color:#92400e">
                Tidak ada data pada periode ini. Laporan tetap bisa diunduh, tetapi isinya kosong.
            </div>
            <button type="submit" form="reportForm" id="btnDownload" class="k-btn k-btn--primary w-full" style="margin-top:8px">Unduh Laporan</button>
        </div>
    </div>
</div>

<script>
const fFrom = document.getElementById('rFrom');
const fTo = document.getElementById('rTo');
const fCam = document.getElementById('rCam');
const fDir = document.getElementById('rDir');

function currentFormat() {
    return document.querySelector('input[name="format"]:checked').value;
}

function buildParams() {
    let from = fFrom.value, to = fTo.value;
    if (from && to && from > to) { [from, to] = [to, from]; fFrom.value = from; fTo.value = to; }
    const p = new URLSearchParams();
    p.set('from', from);
    p.set('to', to);
    p.set('camera_id', fCam.value);
    if (currentFormat() !== 'pdf' && fDir.value) p.set('direction', fDir.value);
    return p;
}

let previewTimer = null;
function schedulePreview() {
    clearTimeout(previewTimer);
    previewTimer = setTimeout(loadPreview, 200);
}

async function loadPreview() {
    const p = buildParams();
    p.set('preview', '1');
    try {
        const d = await (await fetch('report.php?' + p.toString(), { cache: 'no-store' })).json();
        if (!d.ok) return;
        const nf = n => Number(n).toLocaleString('id-ID');
        document.getElementById('pvPeriod').textContent = d.period.label;
        document.getElementById('pvDays').textContent = `${d.days} hari · ${d.active_days} hari ada data`;
        document.getElementById('pvCam').textContent = d.camera;
        document.getElementById('pvDir').textContent = currentFormat() === 'pdf' ? 'Masuk & Keluar' : d.direction;
        document.getElementById('pvIn').textContent = nf(d.total_in) + ' orang';
        document.getElementById('pvOut').textContent = nf(d.total_out) + ' orang';
        document.getElementById('pvRows').textContent = nf(d.total_rows);
        document.getElementById('pvEmpty').classList.toggle('hidden', d.total_rows > 0);
    } catch (e) { /* abaikan */ }
}

function markPreset(key) {
    document.querySelectorAll('.preset-btn').forEach(b => {
        const active = b.dataset.preset === key;
        b.classList.toggle('k-btn--primary', active);
        b.classList.toggle('k-btn--ghost', !active);
    });
}

function markFormat() {
    document.querySelectorAll('.format-opt').forEach(l => {
        const checked = l.querySelector('input').checked;
        l.style.borderColor = checked ? 'var(--k-primary)' : 'var(--k-border)';
        l.style.background = checked ? 'var(--k-surface-alt)' : '';
    });
    const isPdf = currentFormat() === 'pdf';
    fDir.disabled = isPdf;
    document.getElementById('dirNote').style.display = isPdf ? '' : 'none';
}

document.querySelectorAll('.preset-btn').forEach(b => b.addEventListener('click', () => {
    fFrom.value = b.dataset.from;
    fTo.value = b.dataset.to;
    markPreset(b.dataset.preset);
    schedulePreview();
}));
[fFrom, fTo].forEach(el => el.addEventListener('change', () => { markPreset(null); schedulePreview(); }));
[fCam, fDir].forEach(el => el.addEventListener('change', schedulePreview));
document.querySelectorAll('input[name="format"]').forEach(r => r.addEventListener('change', () => { markFormat(); schedulePreview(); }));

function downloadReport() {
    const endpoints = { pdf: 'api/export_pdf.php', excel: 'api/export_excel.php', csv: 'api/export_csv.php' };
    const url = endpoints[currentFormat()] + '?' + buildParams().toString();
    const btn = document.getElementById('btnDownload');
    btn.disabled = true;
    btn.textContent = 'Menyiapkan laporan…';
    window.location.href = url;
    setTimeout(() => { btn.disabled = false; btn.textContent = 'Unduh Laporan'; }, 2500);
}

markPreset('this_month');
markFormat();
loadPreview();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
