<?php
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_role(['owner', 'developer']);
require_once __DIR__ . '/config/settings.php';

$pageTitle = 'Analisa Pola Keramaian';
$pdo = getDBConnection();

$selectedDate = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
$dateExpr = $isSqlite ? "strftime('%Y-%m-%d', event_timestamp)" : "DATE(event_timestamp)";
$hourExpr = $isSqlite ? "CAST(strftime('%H', event_timestamp) AS INTEGER)" : "HOUR(event_timestamp)";

// Total pengunjung pada tanggal terpilih
$totStmt = $pdo->prepare("SELECT COALESCE(SUM(count_value), 0) FROM counting_events WHERE $dateExpr = :d");
$totStmt->execute([':d' => $selectedDate]);
$totalDay = (int)$totStmt->fetchColumn();

// Hitung persentase shift secara aman
$lunchPct = ($totalDay > 0) ? round(($lunchCount ?? 0) / $totalDay * 100, 1) : 0;
$afternoonPct = ($totalDay > 0) ? round(($afternoonCount ?? 0) / $totalDay * 100, 1) : 0;
$dinnerPct = ($totalDay > 0) ? round(($dinnerCount ?? 0) / $totalDay * 100, 1) : 0;

// Peak Hours Query
$peakSql = "SELECT $hourExpr as h, SUM(count_value) as cnt 
            FROM counting_events 
            WHERE $dateExpr = :d 
            GROUP BY h 
            ORDER BY cnt DESC 
            LIMIT 5";
$peakStmt = $pdo->prepare($peakSql);
$peakStmt->execute([':d' => $selectedDate]);
$peakRows = $peakStmt->fetchAll();

// Hitung total per Shift Ayam Bang Jungko
// Shift 1: Makan Siang (11:00 - 14:59)
$lunchStmt = $pdo->prepare("SELECT COALESCE(SUM(count_value), 0) FROM counting_events WHERE $dateExpr = :d AND $hourExpr BETWEEN 11 AND 14");
$lunchStmt->execute([':d' => $selectedDate]);
$lunchCount = (int)$lunchStmt->fetchColumn();
$lunchPct = ($totalDay > 0) ? round(($lunchCount / $totalDay) * 100, 1) : 0;

// Shift 2: Sore Hari (15:00 - 17:59)
$afternoonStmt = $pdo->prepare("SELECT COALESCE(SUM(count_value), 0) FROM counting_events WHERE $dateExpr = :d AND $hourExpr BETWEEN 15 AND 17");
$afternoonStmt->execute([':d' => $selectedDate]);
$afternoonCount = (int)$afternoonStmt->fetchColumn();
$afternoonPct = ($totalDay > 0) ? round(($afternoonCount / $totalDay) * 100, 1) : 0;

// Shift 3: Makan Malam (18:00 s/d Tutup)
$closingTime = getSetting('closing_time', '22:00');
$dinnerStmt = $pdo->prepare("SELECT COALESCE(SUM(count_value), 0) FROM counting_events WHERE $dateExpr = :d AND $hourExpr >= 18");
$dinnerStmt->execute([':d' => $selectedDate]);
$dinnerCount = (int)$dinnerStmt->fetchColumn();
$dinnerPct = ($totalDay > 0) ? round(($dinnerCount / $totalDay) * 100, 1) : 0;

include __DIR__ . '/includes/header.php';
?>

<div class="k-page-header">
    <div>
        <div class="k-page-header__eyebrow"><?= __('analytics_subtitle') ?></div>
        <h1 class="k-page-header__title"><?= __('analytics_title') ?></h1>
    </div>
    <form method="GET" action="analytics.php" class="k-page-header__actions">
        <label for="datePick" class="k-label" style="margin:0;font-weight:400;color:var(--k-text-muted)"><?= __('label_pick_date') ?></label>
        <input type="date" id="datePick" name="date" value="<?= htmlspecialchars($selectedDate) ?>"
               onchange="this.form.submit()" class="k-input" style="width:auto">
        <button type="submit" class="k-btn k-btn--secondary k-btn--sm"><?= __('btn_apply') ?></button>
    </form>
</div>

<!-- Kontribusi tiga shift dalam satu panel -->
<div class="k-panel">
    <div class="k-stat-strip">
        <?php
        $shifts = [
            [__('shift_lunch'),     '11:00 – 14:00', $lunchCount,     $lunchPct],
            [__('shift_afternoon'), '15:00 – 17:00', $afternoonCount, $afternoonPct],
            [__('shift_dinner'),    '18:00 – ' . htmlspecialchars($closingTime), $dinnerCount, $dinnerPct],
        ];
        foreach ($shifts as [$name, $hours, $count, $pct]): ?>
        <div>
            <div class="k-stat-strip__label"><?= $name ?> · <?= $hours ?></div>
            <div class="k-stat-strip__value" data-figure><?= number_format($count) ?></div>
            <div class="k-bar"><div class="k-bar__fill" style="width:<?= (float)$pct ?>%"></div></div>
            <div class="k-stat-strip__meta" style="margin-top:6px"><?= number_format((float)$pct, 1) ?>% <?= __('of_daily_total') ?></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-3" style="margin-top:12px">
    <!-- Jam tersibuk -->
    <div class="k-panel">
        <div class="k-panel__head">
            <div class="k-panel__title"><?= __('rank_peak_hours') ?></div>
            <span class="k-stat-strip__meta" data-figure><?= number_format($totalDay) ?></span>
        </div>
        <?php if (empty($peakRows) || $totalDay === 0): ?>
            <?php $emptyTitle = __('no_data_for_date'); $emptySub = __('rank_peak_subtitle'); include __DIR__ . '/includes/empty_state.php'; ?>
        <?php else: ?>
        <table class="k-table">
            <thead>
                <tr><th>Jam</th><th style="text-align:right">Melintas</th><th style="text-align:right">Keramaian</th></tr>
            </thead>
            <tbody>
            <?php foreach ($peakRows as $idx => $r):
                $h = (int)$r['h']; $cnt = (int)$r['cnt'];
                $pct = $totalDay > 0 ? round($cnt / $totalDay * 100, 1) : 0;
                $level = $pct >= 20 ? ['padat', 'Padat'] : ($pct >= 10 ? ['ramai', 'Ramai'] : ['sepi', 'Sepi']);
            ?>
                <tr>
                    <td class="k-mono"><?= sprintf('%02d:00 – %02d:00', $h, $h + 1) ?></td>
                    <td class="k-mono" style="text-align:right"><?= number_format($cnt) ?></td>
                    <td style="text-align:right"><span class="k-crowd-badge k-crowd-badge--<?= $level[0] ?>"><?= $level[1] ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="k-note" style="margin:12px 16px 16px">
            <strong><?= __('advice_title') ?></strong><br><?= __('advice_body') ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Kurva kepadatan -->
    <div class="k-panel lg:col-span-2">
        <div class="k-panel__head">
            <div class="k-panel__title"><?= __('density_curve_title') ?> · <?= date('d/m', strtotime($selectedDate)) ?></div>
            <div class="flex items-center gap-3">
                <span class="k-legend"><span class="k-legend__mark"></span><?= __('legend_total_traffic') ?></span>
                <span class="k-legend"><span class="k-legend__mark k-legend__mark--out"></span><?= __('legend_visitors_in') ?></span>
            </div>
        </div>
        <div class="k-panel__body">
            <div class="h-72 w-full" id="analyticsWrap"><canvas id="analyticsHourlyChart"></canvas></div>
            <div id="analyticsEmpty" hidden>
                <?php $emptyTitle = __('no_data_for_date'); $emptySub = __('density_curve_subtitle'); include __DIR__ . '/includes/empty_state.php'; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', async function () {
    const t = window.kTheme();
    const tooltip = { displayColors: false, padding: 10, cornerRadius: 4,
        backgroundColor: t.surface, titleColor: t.text, bodyColor: t.muted, borderColor: t.grid, borderWidth: 1 };
    try {
        const data = await (await fetch(`api/analytics.php?type=hourly&date=<?= $selectedDate ?>`)).json();
        const totals = data.map(d => d.total), ins = data.map(d => d.count_in);
        if (!totals.concat(ins).reduce((a, b) => a + Number(b), 0)) {
            document.getElementById('analyticsWrap').hidden = true;
            document.getElementById('analyticsEmpty').hidden = false;
            return;
        }
        const chart = new Chart(document.getElementById('analyticsHourlyChart'), {
            type: 'line',
            data: {
                labels: data.map(d => d.hour),
                datasets: [
                    { label: '<?= __('legend_total_traffic') ?>', data: totals, borderColor: t.in, backgroundColor: 'transparent', fill: false, tension: .25, borderWidth: 2, pointRadius: 2 },
                    { label: '<?= __('legend_visitors_in') ?>', data: ins, borderColor: t.out, borderDash: [4, 4], borderWidth: 2, fill: false, tension: .25, pointRadius: 2 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip },
                scales: {
                    x: { grid: { display: false }, ticks: { color: t.muted, maxRotation: 0 } },
                    y: { beginAtZero: true, grid: { color: t.grid, drawTicks: false }, ticks: { color: t.muted, precision: 0 } }
                }
            }
        });
        window.addEventListener('kontiva:themechange', () => {
            const n = window.kTheme();
            chart.data.datasets[0].borderColor = n.in;
            chart.data.datasets[1].borderColor = n.out;
            chart.options.scales.y.grid.color = n.grid;
            chart.options.scales.y.ticks.color = n.muted;
            chart.options.scales.x.ticks.color = n.muted;
            chart.update('none');
        });
    } catch (e) {
        console.error(e);
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
