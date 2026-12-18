<?php
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
$currentAuthUser = require_role(['owner', 'kasir', 'developer']);
$isDeveloper     = (($currentAuthUser['role'] ?? '') === 'developer');

$pageTitle = 'Status Sistem';

$dbConnected  = false;
$dbDriver     = DB_DRIVER;
$dbLabel      = $dbDriver === 'mysql' ? DB_NAME : basename(SQLITE_FILE);
$dbError      = null;
$totalEvents  = 0;
$todayEvents  = 0;
$totalCameras = 0;
$activeCams   = 0;
$defaultCamId = '';
$logs         = [];
$anyFreshHb   = false;
$hbFps        = 0.0;

try {
    $pdo = getDBConnection();
    $pdo->query('SELECT 1');
    $dbConnected  = true;
    $dbDriver     = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $dbLabel      = $dbDriver === 'mysql' ? DB_NAME : basename(SQLITE_FILE);
    $totalEvents  = (int)$pdo->query("SELECT COUNT(*) FROM counting_events")->fetchColumn();
    $evDateExpr   = $dbDriver === 'sqlite' ? "strftime('%Y-%m-%d', event_timestamp)" : "DATE(event_timestamp)";
    $today        = date('Y-m-d');
    $todayEvents  = (int)$pdo->query("SELECT COUNT(*) FROM counting_events WHERE {$evDateExpr} = '{$today}'")->fetchColumn();
    $totalCameras = (int)$pdo->query("SELECT COUNT(*) FROM cameras")->fetchColumn();
    $activeCams   = (int)$pdo->query("SELECT COUNT(*) FROM cameras WHERE is_active = 1")->fetchColumn();
    $defaultCamId = resolveDefaultCameraId($pdo) ?? '';

    try {
        $hbRows = $pdo->query(
            "SELECT h.id_kamera, h.status_stream, h.fps, h.timestamp
             FROM heartbeat_sistem h
             INNER JOIN (
                 SELECT id_kamera, MAX(timestamp) AS latest
                 FROM heartbeat_sistem
                 GROUP BY id_kamera
             ) m ON h.id_kamera = m.id_kamera AND h.timestamp = m.latest"
        )->fetchAll();
        foreach ($hbRows as $hb) {
            if (!empty($hb['timestamp']) && (time() - strtotime($hb['timestamp'])) <= 300 && $hb['status_stream'] === 'online') {
                $anyFreshHb = true;
                $hbFps = max($hbFps, (float)($hb['fps'] ?? 0.0));
            }
        }
    } catch (Exception $e) {}

    if ($isDeveloper) {
        try {
            $logs = $pdo->query("SELECT id, timestamp, level, sumber, pesan FROM log_sistem ORDER BY timestamp DESC LIMIT 15")->fetchAll();
        } catch (Exception $e) {
            $logs = [];
        }
        if (empty($logs)) {
            try {
                $logs = $pdo->query("SELECT id, created_at AS timestamp, level, source AS sumber, message AS pesan FROM system_logs ORDER BY created_at DESC LIMIT 15")->fetchAll();
            } catch (Exception $e) {
                $logs = [];
            }
        }
    }
} catch (Exception $e) {
    $dbConnected = false;
    $dbError = $e->getMessage();
}

$visionBaseUrl = getVisionBaseUrl();
$liveWorker    = fetchAllWorkersStatus(1500); // gabungan semua kamera
$streamActive  = $liveWorker['running'] || $anyFreshHb;
$workerPaused  = $liveWorker['paused'];
$streamFps     = $liveWorker['fps'] > 0 ? $liveWorker['fps'] : $hbFps;

include __DIR__ . '/includes/header.php';
?>

<div class="k-page-header">
    <div>
        <div class="k-page-header__eyebrow"><?= __('sys_subtitle') ?></div>
        <h1 class="k-page-header__title"><?= __('sys_title') ?></h1>
    </div>
    <div class="k-page-header__actions">
        <span class="k-stat-strip__meta" id="sysLastSync">Pembaruan: <?= e(date('H:i:s')) ?></span>
    </div>
</div>

<!-- Diagnostik dinamis (sinkron otomatis dengan api/dev_health.php) -->
<div class="k-panel">
    <div class="k-stat-strip">
        <div>
            <div class="k-stat-strip__label"><?= __('metric_web_app') ?></div>
            <div class="k-stat-strip__value" style="margin-top:4px" id="statWebVal">PHP <?= e(PHP_VERSION) ?></div>
            <div class="k-stat-strip__meta" style="margin-top:6px">
                <span class="k-status k-status--on" id="statWebBadge">
                    <span class="k-status__dot"></span>
                    <span id="statWebMeta"><?= isProductionEnv() ? 'Produksi' : 'Pengembangan' ?> · <?= e(PHP_SAPI) ?></span>
                </span>
            </div>
        </div>
        <div>
            <div class="k-stat-strip__label"><?= __('metric_storage') ?></div>
            <div class="k-stat-strip__value" style="margin-top:4px" id="statDbVal"><?= $dbConnected ? strtoupper(e($dbDriver)) : 'Terputus' ?></div>
            <div class="k-stat-strip__meta" style="margin-top:6px">
                <span class="k-status <?= $dbConnected ? 'k-status--on' : 'k-status--off' ?>" id="statDbBadge">
                    <span class="k-status__dot"></span>
                    <span id="statDbMeta"><?= $dbConnected ? e($dbLabel) : e($dbError ?: 'Gagal terhubung') ?></span>
                </span>
            </div>
        </div>
        <div>
            <div class="k-stat-strip__label"><?= __('metric_records') ?></div>
            <div class="k-stat-strip__value" style="margin-top:4px" id="statTotalEvents" data-figure><?= number_format($totalEvents) ?></div>
            <div class="k-stat-strip__meta" style="margin-top:6px" id="statCamMeta"><?= number_format($todayEvents) ?> hari ini · <?= $activeCams ?>/<?= $totalCameras ?> kamera aktif</div>
        </div>
        <div>
            <div class="k-stat-strip__label"><?= __('metric_camera_detector') ?></div>
            <div class="k-stat-strip__value" style="margin-top:4px" id="statWorkerVal">
                <?= $streamActive ? __('val_detecting_now') : ($workerPaused ? 'Dijeda' : 'Tidak Terhubung') ?>
            </div>
            <div class="k-stat-strip__meta" style="margin-top:6px">
                <span class="k-status <?= $streamActive ? 'k-status--on' : 'k-status--off' ?>" id="statWorkerBadge">
                    <span class="k-status__dot"></span>
                    <span id="statWorkerMeta">
                        <?php if ($streamActive): ?>
                            Online<?= $streamFps > 0 ? ' · ' . number_format($streamFps, 1) . ' fps' : '' ?>
                        <?php elseif ($workerPaused): ?>
                            Standby (Dijeda)
                        <?php else: ?>
                            Offline · <?= e($visionBaseUrl) ?>
                        <?php endif; ?>
                    </span>
                </span>
            </div>
        </div>
    </div>
</div>

<?php if ($isDeveloper): ?>
<!-- Log aktivitas sistem (khusus Tim IT) -->
<div class="k-panel" style="margin-top:12px">
    <div class="k-panel__head">
        <div class="k-panel__title"><?= __('sys_logs_title') ?></div>
        <div class="flex items-center gap-3">
            <span class="k-stat-strip__meta" id="sysLogCount"><?= count($logs) ?> entri terakhir</span>
            <a href="logs.php" class="k-panel__link">Lihat semua</a>
        </div>
    </div>
    <div id="sysLogsContainer">
        <?php if (empty($logs)): ?>
            <?php $emptyTitle = __('no_sys_logs'); $emptySub = 'Log muncul setelah sistem mencatat aktivitas.'; include __DIR__ . '/includes/empty_state.php'; ?>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="k-table">
                <thead>
                    <tr>
                        <th style="white-space:nowrap">Waktu</th>
                        <th style="white-space:nowrap">Level</th>
                        <th style="white-space:nowrap">Sumber</th>
                        <th>Pesan</th>
                    </tr>
                </thead>
                <tbody id="sysLogsBody">
                    <?php foreach ($logs as $l): ?>
                    <tr>
                        <td class="k-mono text-xs" style="white-space:nowrap;color:var(--k-text-muted)"><?= e((string)($l['timestamp'] ?? '')) ?></td>
                        <td style="white-space:nowrap">
                            <span class="k-badge <?= $l['level'] === 'ERROR' ? 'k-badge--danger' : ($l['level'] === 'WARNING' ? 'k-badge--warn' : 'k-badge--info') ?>">
                                <?= e((string)($l['level'] ?? 'INFO')) ?>
                            </span>
                        </td>
                        <td class="text-xs font-medium" style="white-space:nowrap"><?= e(strtoupper((string)($l['sumber'] ?? 'system'))) ?></td>
                        <td class="text-sm"><?= e((string)($l['pesan'] ?? '')) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<script>
(function() {
    function esc(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    async function refreshSystemHealth() {
        if (document.hidden) return;
        try {
            const res = await fetch('api/dev_health.php', { cache: 'no-store' });
            const json = await res.json();
            if (!json || !json.data) return;

            const d = json.data;
            if (d.web) {
                document.getElementById('statWebVal').textContent = 'PHP ' + d.web.php_version;
                document.getElementById('statWebMeta').textContent =
                    (d.web.app_env === 'production' ? 'Produksi' : 'Pengembangan') + ' · ' + (d.web.sapi || '');
            }
            if (d.database) {
                const dbOk = !!d.database.connected;
                document.getElementById('statDbVal').textContent = dbOk ? String(d.database.driver || '').toUpperCase() : 'Terputus';
                document.getElementById('statDbBadge').className = 'k-status ' + (dbOk ? 'k-status--on' : 'k-status--off');
                document.getElementById('statDbMeta').textContent = dbOk ? (d.database.name || '') : (d.database.error || 'Gagal terhubung');
            }
            if (d.counts) {
                document.getElementById('statTotalEvents').textContent = Number(d.counts.total_events || 0).toLocaleString('id-ID');
                document.getElementById('statCamMeta').textContent =
                    `${Number(d.counts.total_today || 0).toLocaleString('id-ID')} hari ini · ${d.counts.active_cameras || 0}/${d.counts.total_cameras || 0} kamera aktif`;
            }
            if (d.worker) {
                const w = d.worker;
                const valEl = document.getElementById('statWorkerVal');
                const badgeEl = document.getElementById('statWorkerBadge');
                const metaEl = document.getElementById('statWorkerMeta');
                if (w.running) {
                    valEl.textContent = <?= json_encode(__('val_detecting_now')) ?>;
                    badgeEl.className = 'k-status k-status--on';
                    metaEl.textContent = 'Online' + (w.total_workers > 1 ? ` · ${w.running_count}/${w.total_workers} kamera` : '') + (w.fps > 0 ? ` · ${Number(w.fps).toFixed(1)} fps` : '');
                } else if (w.paused) {
                    valEl.textContent = 'Dijeda';
                    badgeEl.className = 'k-status k-status--off';
                    metaEl.textContent = 'Standby (Dijeda)';
                } else {
                    valEl.textContent = 'Tidak Terhubung';
                    badgeEl.className = 'k-status k-status--off';
                    metaEl.textContent = 'Offline · ' + (w.vision_base_url || '');
                }
            }
            const countEl = document.getElementById('sysLogCount');
            const container = document.getElementById('sysLogsContainer');
            if (countEl && container && Array.isArray(d.recent_logs)) {
                countEl.textContent = `${d.recent_logs.length} entri terakhir`;
                if (d.recent_logs.length > 0) {
                    const rows = d.recent_logs.map(l => {
                        const cls = l.level === 'ERROR' ? 'k-badge--danger' : (l.level === 'WARNING' ? 'k-badge--warn' : 'k-badge--info');
                        return `<tr>
                            <td class="k-mono text-xs" style="white-space:nowrap;color:var(--k-text-muted)">${esc(l.timestamp)}</td>
                            <td style="white-space:nowrap"><span class="k-badge ${cls}">${esc(l.level)}</span></td>
                            <td class="text-xs font-medium" style="white-space:nowrap">${esc(String(l.sumber || 'system').toUpperCase())}</td>
                            <td class="text-sm">${esc(l.pesan)}</td>
                        </tr>`;
                    }).join('');
                    container.innerHTML = `<div class="overflow-x-auto"><table class="k-table"><thead><tr><th style="white-space:nowrap">Waktu</th><th style="white-space:nowrap">Level</th><th style="white-space:nowrap">Sumber</th><th>Pesan</th></tr></thead><tbody id="sysLogsBody">${rows}</tbody></table></div>`;
                }
            }
            if (d.server_time) {
                document.getElementById('sysLastSync').textContent = 'Pembaruan: ' + d.server_time.substring(11, 19);
            }
        } catch (e) {}
    }

    setInterval(refreshSystemHealth, 15000);
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) refreshSystemHealth();
    });
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
