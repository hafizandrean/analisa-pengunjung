<?php
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_login();

$pageTitle = 'Dashboard Ringkasan';
$pdo = getDBConnection();

$selectedCamera = $_GET['camera_id'] ?? 'all';
$camFilter = ($selectedCamera !== 'all') ? "AND camera_id = :cam" : "";
$params = ($selectedCamera !== 'all') ? [':cam' => $selectedCamera] : [];

// Ambil daftar kamera untuk dropdown filter
$cameras = $pdo->query("SELECT id, name, location FROM cameras WHERE is_active = 1 ORDER BY name ASC")->fetchAll();

// 1. Data Ringkasan Hari Ini
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
// 7 hari terakhir = hari ini + 6 hari sebelumnya (bukan 8 hari)
$sevenDaysAgo = date('Y-m-d', strtotime('-6 days'));
$fourteenDaysAgo = date('Y-m-d', strtotime('-13 days'));

// Hari Ini
$inStmt = $pdo->prepare("SELECT COALESCE(SUM(count_value), 0) FROM counting_events WHERE DATE(event_timestamp) = :d AND direction = 'IN' $camFilter");
$inStmt->execute(array_merge([':d' => $today], $params));
$todayIn = (int)$inStmt->fetchColumn();

$outStmt = $pdo->prepare("SELECT COALESCE(SUM(count_value), 0) FROM counting_events WHERE DATE(event_timestamp) = :d AND direction = 'OUT' $camFilter");
$outStmt->execute(array_merge([':d' => $today], $params));
$todayOut = (int)$outStmt->fetchColumn();
// Pengunjung = orang yang MASUK (IN). OUT adalah orang yang sama saat pulang, jadi tidak dijumlahkan.
$totalToday = $todayIn;

// Kemarin
$yestStmt = $pdo->prepare("SELECT COALESCE(SUM(count_value), 0) FROM counting_events WHERE DATE(event_timestamp) = :d AND direction = 'IN' $camFilter");
$yestStmt->execute(array_merge([':d' => $yesterday], $params));
$yesterdayTotal = (int)$yestStmt->fetchColumn();
$trendToday = $yesterdayTotal > 0 ? round((($totalToday - $yesterdayTotal) / $yesterdayTotal) * 100, 1) : 0;

// Minggu Ini (7 hari)
$weekStmt = $pdo->prepare("SELECT COALESCE(SUM(count_value), 0) FROM counting_events WHERE DATE(event_timestamp) >= :w AND direction = 'IN' $camFilter");
$weekStmt->execute(array_merge([':w' => $sevenDaysAgo], $params));
$totalWeek = (int)$weekStmt->fetchColumn();

// Minggu Lalu
$lastWeekStmt = $pdo->prepare("SELECT COALESCE(SUM(count_value), 0) FROM counting_events WHERE DATE(event_timestamp) >= :w1 AND DATE(event_timestamp) < :w2 AND direction = 'IN' $camFilter");
$lastWeekStmt->execute(array_merge([':w1' => $fourteenDaysAgo, ':w2' => $sevenDaysAgo], $params));
$lastWeekTotal = (int)$lastWeekStmt->fetchColumn();
$trendWeek = $lastWeekTotal > 0 ? round((($totalWeek - $lastWeekTotal) / $lastWeekTotal) * 100, 1) : 0;

$averageDaily = $totalWeek > 0 ? round($totalWeek / 7.0, 1) : 0;

// Jam Tersibuk
$isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
$hourExpr = $isSqlite ? "CAST(strftime('%H', event_timestamp) AS INTEGER)" : "HOUR(event_timestamp)";
$busiestStmt = $pdo->prepare("SELECT $hourExpr as h, SUM(count_value) as cnt FROM counting_events WHERE DATE(event_timestamp) = :d AND direction = 'IN' $camFilter GROUP BY h ORDER BY cnt DESC LIMIT 1");
$busiestStmt->execute(array_merge([':d' => $today], $params));
$busiestRow = $busiestStmt->fetch();
$busiestHour = ($busiestRow && isset($busiestRow['h'])) ? sprintf("%02d:00 - %02d:00", $busiestRow['h'], $busiestRow['h'] + 1) : "Belum Ada Data";
$busiestCount = ($busiestRow && isset($busiestRow['cnt'])) ? (int)$busiestRow['cnt'] : 0;

// 8 Event Terakhir
$recentStmt = $pdo->prepare("SELECT e.*, c.name as camera_name FROM counting_events e LEFT JOIN cameras c ON e.camera_id = c.id " . ($camFilter ? "WHERE e.camera_id = :cam" : "") . " ORDER BY e.event_timestamp DESC LIMIT 8");
$recentStmt->execute($params);
$recentEvents = $recentStmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<!-- Judul halaman + filter kamera -->
<div class="k-page-header">
    <div>
        <div class="k-page-header__eyebrow">Dashboard</div>
        <h1 class="k-page-header__title"><?= __('dash_title') ?></h1>
    </div>
    <form method="GET" action="index.php" class="k-page-header__actions">
        <label for="camFilter" class="k-label" style="margin:0;font-weight:400;color:var(--k-text-muted)">
            <?= __('filter_camera') ?>
        </label>
        <select id="camFilter" name="camera_id" onchange="this.form.submit()"
                class="k-input" style="width:auto;min-width:150px">
            <option value="all"><?= __('all_cctv_cams') ?></option>
            <?php foreach ($cameras as $cam): ?>
                <option value="<?= htmlspecialchars($cam['id']) ?>" <?= $selectedCamera === $cam['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cam['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<!-- Angka utama: pengunjung hari ini -->
<section class="k-hero">
    <div class="k-hero__label"><?= __('metric_today') ?></div>
    <div class="k-hero__value" data-figure id="dashTotalToday"><?= number_format($totalToday) ?></div>
    <div class="k-hero__meta">
        <span><?= __('badge_in') ?> <strong data-figure><?= number_format($todayIn) ?></strong></span>
        <span><?= __('badge_out') ?> <strong data-figure><?= number_format($todayOut) ?></strong></span>
        <span><?= __('metric_inside') ?> <strong data-figure id="dashDineIn"><?= max(0, $todayIn - $todayOut) ?></strong></span>
    </div>
    <div class="k-hero__meta" style="margin-top:6px">
        <?php if ($yesterdayTotal > 0): ?>
            <span class="k-delta <?= $trendToday > 0 ? 'k-delta--up' : ($trendToday < 0 ? 'k-delta--down' : 'k-delta--flat') ?>">
                <?= $trendToday > 0 ? '▲' : ($trendToday < 0 ? '▼' : '—') ?>
                <?= $trendToday != 0 ? rtrim(rtrim(number_format(abs($trendToday), 1), '0'), '.') . '%' : '' ?>
                <?= __('vs_yesterday') ?>
            </span>
        <?php else: ?>
            <span class="k-delta k-delta--flat">— belum ada pembanding kemarin</span>
        <?php endif; ?>
    </div>
</section>

<!-- Tiga metrik lain: satu panel, dipisah garis -->
<div class="k-panel">
    <div class="k-stat-strip">
        <div>
            <div class="k-stat-strip__label"><?= __('metric_week') ?></div>
            <div class="k-stat-strip__value" data-figure><?= number_format($totalWeek) ?></div>
            <div class="k-stat-strip__meta">
                <?php if ($lastWeekTotal > 0): ?>
                    <span class="k-delta <?= $trendWeek > 0 ? 'k-delta--up' : ($trendWeek < 0 ? 'k-delta--down' : 'k-delta--flat') ?>">
                        <?= $trendWeek > 0 ? '▲' : ($trendWeek < 0 ? '▼' : '—') ?>
                        <?= $trendWeek != 0 ? rtrim(rtrim(number_format(abs($trendWeek), 1), '0'), '.') . '%' : '' ?>
                        <?= __('vs_last_week') ?>
                    </span>
                <?php else: ?>
                    <span class="k-delta k-delta--flat">— belum ada pembanding</span>
                <?php endif; ?>
            </div>
        </div>
        <div>
            <div class="k-stat-strip__label"><?= __('metric_avg_daily') ?></div>
            <div class="k-stat-strip__value" data-figure><?= number_format($averageDaily, 1) ?></div>
            <div class="k-stat-strip__meta"><?= __('unit_people_per_day', 'orang / hari') ?></div>
        </div>
        <div>
            <div class="k-stat-strip__label"><?= __('metric_busiest_hour') ?></div>
            <div class="k-stat-strip__value" data-figure><?= $busiestCount > 0 ? htmlspecialchars($busiestHour) : '—' ?></div>
            <div class="k-stat-strip__meta">
                <?= $busiestCount > 0 ? number_format($busiestCount) . ' ' . __('crossings') : 'Belum ada data' ?>
            </div>
        </div>
    </div>
</div>

<!-- Grafik -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-3" style="margin-top:12px">
    <div class="k-panel lg:col-span-2">
        <div class="k-panel__head">
            <div class="k-panel__title"><?= __('chart_hourly_title') ?></div>
            <div class="flex items-center gap-3">
                <span class="k-legend"><span class="k-legend__mark"></span><?= __('badge_in') ?></span>
                <span class="k-legend"><span class="k-legend__mark k-legend__mark--out"></span><?= __('badge_out') ?></span>
            </div>
        </div>
        <div class="k-panel__body">
            <div class="h-64 w-full" id="hourlyCanvasWrap"><canvas id="hourlyChart"></canvas></div>
            <div id="hourlyEmpty" hidden>
                <?php $emptyTitle = 'Belum ada yang melintas hari ini.'; $emptySub = __('chart_hourly_subtitle'); include __DIR__ . '/includes/empty_state.php'; ?>
            </div>
        </div>
    </div>

    <div class="k-panel">
        <div class="k-panel__head">
            <div class="k-panel__title"><?= __('chart_daily_title') ?></div>
        </div>
        <div class="k-panel__body">
            <div class="h-64 w-full" id="dailyCanvasWrap"><canvas id="dailyChart"></canvas></div>
            <div id="dailyEmpty" hidden>
                <?php $emptyTitle = 'Belum ada data tujuh hari terakhir.'; $emptySub = ''; include __DIR__ . '/includes/empty_state.php'; ?>
            </div>
        </div>
    </div>
</div>

<!-- Kamera & aktivitas terkini -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-3" style="margin-top:12px">
    <div class="k-panel">
        <div class="k-panel__head">
            <div class="k-panel__title"><?= __('cctv_status_title') ?></div>
            <span class="k-status k-status--off" id="dashCamStatus">
                <span class="k-status__dot"></span><span id="dashCamStatusText">Menunggu</span>
            </span>
        </div>
        <div class="k-panel__body">
            <div class="k-cam-frame">
                <img id="dashLiveStream" src="" class="w-full h-full object-cover hidden" alt="">
                <div id="dashLiveFallback" class="k-cam-frame__fallback">
                    <div class="k-cam-frame__title"><?= __('cctv_status_standby') ?></div>
                    <div class="k-cam-frame__desc"><?= __('cctv_status_standby_desc') ?></div>
                </div>
            </div>
            <table class="k-table" style="margin-top:8px">
                <tbody>
                    <tr><td>Pendeteksi</td><td style="text-align:right"><?= __('detector_auto') ?></td></tr>
                    <tr><td>Penyimpanan</td><td style="text-align:right"><?= __('storage_live') ?></td></tr>
                    <tr><td>Keamanan</td><td style="text-align:right"><?= __('security_safe') ?></td></tr>
                </tbody>
            </table>
            <?php if (in_array($_SESSION['user']['role'] ?? '', ['owner', 'kasir', 'developer'], true)): ?>
            <a href="cameras.php" class="k-btn k-btn--secondary k-btn--block" style="margin-top:12px"><?= __('btn_adjust_line') ?></a>
            <?php endif; ?>
        </div>
    </div>

    <div class="k-panel lg:col-span-2">
        <div class="k-panel__head">
            <div class="k-panel__title"><?= __('recent_activity_title') ?></div>
            <a href="history.php" class="k-panel__link"><?= __('view_all') ?></a>
        </div>
        <?php if (empty($recentEvents)): ?>
            <?php $emptyTitle = __('no_recent_events'); $emptySub = 'Baris akan muncul begitu kamera mengirim hitungan pertama.'; include __DIR__ . '/includes/empty_state.php'; ?>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="k-table">
                <thead>
                    <tr>
                        <th><?= __('th_time') ?></th>
                        <th><?= __('th_camera') ?></th>
                        <th><?= __('th_direction') ?></th>
                        <th><?= __('th_track_id') ?></th>
                        <th style="text-align:right"><?= __('th_confidence') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentEvents as $evt): ?>
                    <tr>
                        <td class="k-mono"><?= date('H:i:s', strtotime($evt['event_timestamp'])) ?></td>
                        <td><?= htmlspecialchars($evt['camera_name'] ?: 'CCTV') ?></td>
                        <td>
                            <?php if ($evt['direction'] === 'IN'): ?>
                                <span class="k-dir k-dir--in">Masuk</span>
                            <?php else: ?>
                                <span class="k-dir k-dir--out">Keluar</span>
                            <?php endif; ?>
                        </td>
                        <td class="k-mono" style="color:var(--k-text-muted)"><?= htmlspecialchars($evt['track_id'] ?: '—') ?></td>
                        <td class="k-mono" style="text-align:right;color:var(--k-text-muted)"><?= number_format($evt['confidence'] * 100, 1) ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', async function () {
    const selectedCam = '<?= htmlspecialchars($selectedCamera) ?>';
    const kCharts = [];
    const t = window.kTheme();

    function paint(chart) {
        const c = window.kTheme();
        chart.data.datasets.forEach((d, i) => { d.backgroundColor = i === 0 ? c.in : c.out; });
        chart.options.scales.y.grid.color = c.grid;
        chart.options.scales.y.ticks.color = c.muted;
        chart.options.scales.x.ticks.color = c.muted;
        chart.update('none');
    }
    window.addEventListener('kontiva:themechange', () => kCharts.forEach(paint));

    // Keadaan kosong: sembunyikan kanvas, tampilkan garis hitung. Tidak ada sumbu 0–1.0.
    function showEmpty(canvasId, emptyId) {
        document.getElementById(canvasId).hidden = true;
        document.getElementById(emptyId).hidden = false;
    }

    const tooltip = {
        displayColors: false, padding: 10, cornerRadius: 4,
        backgroundColor: t.surface, titleColor: t.text, bodyColor: t.muted,
        borderColor: t.grid, borderWidth: 1
    };

    // 1. Distribusi per jam
    try {
        const hourlyData = await (await fetch(`api/analytics.php?type=hourly&camera_id=${selectedCam}`)).json();
        const inData = hourlyData.map(d => d.count_in);
        const outData = hourlyData.map(d => d.count_out);
        const total = inData.concat(outData).reduce((a, b) => a + Number(b), 0);
        if (!total) {
            showEmpty('hourlyCanvasWrap', 'hourlyEmpty');
        } else {
            kCharts.push(new Chart(document.getElementById('hourlyChart'), {
                type: 'bar',
                data: {
                    labels: hourlyData.map(d => d.hour),
                    datasets: [
                        { label: 'Masuk', data: inData, backgroundColor: t.in },
                        { label: 'Keluar', data: outData, backgroundColor: t.out }
                    ]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: t.muted } },
                        y: { beginAtZero: true, grid: { color: t.grid, drawTicks: false }, ticks: { color: t.muted, precision: 0 } }
                    }
                }
            }));
        }
    } catch (e) { showEmpty('hourlyCanvasWrap', 'hourlyEmpty'); }

    // 2. Tren tujuh hari
    try {
        const dailyData = await (await fetch(`api/analytics.php?type=daily&days=7`)).json();
        const dTotals = dailyData.map(d => d.count_in);
        if (!dTotals.reduce((a, b) => a + Number(b), 0)) {
            showEmpty('dailyCanvasWrap', 'dailyEmpty');
        } else {
            kCharts.push(new Chart(document.getElementById('dailyChart'), {
                type: 'bar',
                data: {
                    labels: dailyData.map(d => d.day_name),
                    datasets: [{ label: 'Pengunjung', data: dTotals, backgroundColor: t.in }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: t.muted } },
                        y: { beginAtZero: true, grid: { color: t.grid, drawTicks: false }, ticks: { color: t.muted, precision: 0 } }
                    }
                }
            }));
        }
    } catch (e) { showEmpty('dailyCanvasWrap', 'dailyEmpty'); }

    // 3. Status kamera
    const VISION_BASE_URL = <?= json_encode(getVisionBaseUrl()) ?>;
    const SELECTED_CAM = <?= json_encode($selectedCamera) ?>;
    async function checkDashStream() {
        try {
            const qs = SELECTED_CAM !== 'all' ? ('?camera_id=' + encodeURIComponent(SELECTED_CAM)) : '';
            const data = await (await fetch('api/stream_control.php' + qs, { cache: 'no-store' })).json();
            const img = document.getElementById('dashLiveStream');
            const fallback = document.getElementById('dashLiveFallback');
            const status = document.getElementById('dashCamStatus');
            const label = document.getElementById('dashCamStatusText');
            const feedBase = data.feed_url || (VISION_BASE_URL + '/video_feed');
            const statsCamId = data.camera_id || (data.stats ? data.stats.camera_id : null);
            const matchesSelected = (SELECTED_CAM === 'all' || !statsCamId || statsCamId === SELECTED_CAM);
            if (data.running && matchesSelected) {
                // Ganti sumber video bila kamera yang ditampilkan berubah
                if (img.dataset.feed !== feedBase) {
                    img.dataset.feed = feedBase;
                    img.src = feedBase + '?' + Date.now();
                }
                if (img.classList.contains('hidden')) {
                    img.classList.remove('hidden');
                }
                fallback.classList.add('hidden');
                status.className = 'k-status k-status--on';
                label.textContent = (SELECTED_CAM === 'all' && data.total > 1)
                    ? `Online · ${data.running_count}/${data.total} kamera`
                    : 'Online';
            } else {
                img.classList.add('hidden');
                if (img.getAttribute('src')) img.src = '';
                img.dataset.feed = '';
                fallback.classList.remove('hidden');
                status.className = 'k-status k-status--off';
                label.textContent = data.connecting && matchesSelected ? 'Menghubungkan' : 'Standby';
            }
        } catch (e) {}
    }
    checkDashStream();
    setInterval(checkDashStream, 4000);
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
