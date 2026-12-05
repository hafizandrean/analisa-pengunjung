<?php
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_role('developer');

$pageTitle = 'Status Sistem';
$pdo = getDBConnection();

$dbDriver     = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$totalEvents  = (int)$pdo->query("SELECT COUNT(*) FROM counting_events")->fetchColumn();
$totalCameras = (int)$pdo->query("SELECT COUNT(*) FROM cameras")->fetchColumn();

// Log sistem (tabel lama: system_logs; kalau tidak ada, jangan gagalkan halaman)
$logs = [];
try {
    $logs = $pdo->query("SELECT * FROM system_logs ORDER BY created_at DESC LIMIT 20")->fetchAll();
} catch (Exception $e) {
    $logs = [];
}

// Worker AI
$streamActive = false;
$streamFps = 0.0;
$ch = curl_init("http://127.0.0.1:8080/status");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT_MS, 500);
$resp = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($code === 200 && $resp) {
    $st = json_decode($resp, true);
    if ($st && !empty($st['is_active'])) {
        $streamActive = true;
        $streamFps = (float)($st['fps'] ?? 0.0);
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="k-page-header">
    <div>
        <div class="k-page-header__eyebrow"><?= __('sys_subtitle') ?></div>
        <h1 class="k-page-header__title"><?= __('sys_title') ?></h1>
    </div>
</div>

<!-- Diagnostik dalam satu panel bergaris pemisah -->
<div class="k-panel">
    <div class="k-stat-strip">
        <div>
            <div class="k-stat-strip__label"><?= __('metric_web_app') ?></div>
            <div class="k-stat-strip__value"><?= __('val_active_normal') ?></div>
            <div class="k-stat-strip__meta">
                <span class="k-status k-status--on"><span class="k-status__dot"></span><?= __('status_running_smooth') ?></span>
            </div>
        </div>
        <div>
            <div class="k-stat-strip__label"><?= __('metric_storage') ?></div>
            <div class="k-stat-strip__value"><?= __('val_connected') ?></div>
            <div class="k-stat-strip__meta">
                <span class="k-status k-status--on"><span class="k-status__dot"></span><?= __('status_db_ready') ?></span>
            </div>
        </div>
        <div>
            <div class="k-stat-strip__label"><?= __('metric_records') ?></div>
            <div class="k-stat-strip__value" data-figure><?= number_format($totalEvents) ?></div>
            <div class="k-stat-strip__meta"><?= $totalCameras ?> <?= __('registered_cams') ?></div>
        </div>
        <div>
            <div class="k-stat-strip__label"><?= __('metric_camera_detector') ?></div>
            <div class="k-stat-strip__value"><?= $streamActive ? __('val_detecting_now') : __('val_auto_count') ?></div>
            <div class="k-stat-strip__meta">
                <span class="k-status <?= $streamActive ? 'k-status--on' : 'k-status--off' ?>">
                    <span class="k-status__dot"></span>
                    <?= $streamActive ? 'Online' . ($streamFps > 0 ? ' · ' . number_format($streamFps, 1) . ' fps' : '') : __('standby_state') ?>
                </span>
            </div>
        </div>
    </div>
</div>

<!-- Cara menghubungkan kamera -->
<div class="k-panel" style="margin-top:12px">
    <div class="k-panel__head">
        <div class="k-panel__title"><?= __('cctv_connect_guide') ?></div>
    </div>
    <div class="k-panel__body">
        <p style="font-size:13px;color:var(--k-text-muted);margin-bottom:10px"><?= __('cctv_connect_desc') ?></p>
        <div class="k-code">
            <div class="k-code__comment"><?= __('run_cctv_cmd_comment') ?></div>
            python vision/worker_php.py --video "samples/video_sample.mp4" --api "http://127.0.0.1:8000/api/events.php"
        </div>
    </div>
</div>

<!-- Log aktivitas sistem -->
<div class="k-panel" style="margin-top:12px">
    <div class="k-panel__head">
        <div class="k-panel__title"><?= __('sys_logs_title') ?></div>
        <span class="k-stat-strip__meta"><?= count($logs) ?> entri terakhir</span>
    </div>
    <?php if (empty($logs)): ?>
        <?php $emptyTitle = __('no_sys_logs'); $emptySub = 'Log muncul setelah sistem mencatat aktivitas.'; include __DIR__ . '/includes/empty_state.php'; ?>
    <?php else: ?>
    <table class="k-table">
        <tbody>
            <?php foreach ($logs as $l): ?>
            <tr>
                <td style="width:150px" class="k-mono"><?= htmlspecialchars($l['created_at']) ?></td>
                <td style="width:90px">
                    <span class="k-badge <?= $l['level'] === 'ERROR' ? 'k-badge--danger' : ($l['level'] === 'WARNING' ? 'k-badge--warn' : 'k-badge--muted') ?>">
                        <?= htmlspecialchars($l['level']) ?>
                    </span>
                </td>
                <td><?= htmlspecialchars($l['message']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
