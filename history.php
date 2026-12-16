<?php
define('KONTIVA_APP', true);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_login();

$pageTitle = 'Riwayat Penyeberangan Garis Virtual';
$pdo = getDBConnection();

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$pageSize = 15;
$direction = isset($_GET['direction']) ? strtoupper(trim($_GET['direction'])) : '';
$cameraId = isset($_GET['camera_id']) && $_GET['camera_id'] !== 'all' ? trim($_GET['camera_id']) : '';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$from = $_GET['from'] ?? '';
$to   = $_GET['to']   ?? '';
if ($from && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = '';
if ($to   && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = '';
$userRole = $_SESSION['user']['role'] ?? 'kasir';

$cameras = $pdo->query("SELECT id, name FROM cameras ORDER BY name ASC")->fetchAll();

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

if ($from) {
    $where[] = "DATE(e.event_timestamp) >= ?";
    $params[] = $from;
}

if ($to) {
    $where[] = "DATE(e.event_timestamp) <= ?";
    $params[] = $to;
}

if ($search) {
    $castType = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? 'TEXT' : 'CHAR';
    $where[] = "(e.direction LIKE ? OR c.name LIKE ? OR CAST(e.track_id AS {$castType}) LIKE ?)";
    $term = "%$search%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

$whereSql = count($where) > 0 ? "WHERE " . implode(" AND ", $where) : "";

// Count Total
$countSql = "SELECT COUNT(*) FROM counting_events e LEFT JOIN cameras c ON e.camera_id = c.id $whereSql";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1, ceil($total / $pageSize));

// Paginated Records
$offset = ($page - 1) * $pageSize;
$dataSql = "SELECT e.*, c.name as camera_name 
            FROM counting_events e 
            LEFT JOIN cameras c ON e.camera_id = c.id 
            $whereSql 
            ORDER BY e.event_timestamp DESC 
            LIMIT $pageSize OFFSET $offset";
$stmt = $pdo->prepare($dataSql);
$stmt->execute($params);
$records = $stmt->fetchAll();

// URL Export
$exportParams = [
    'from'      => $from ?: date('Y-m-01'),
    'to'        => $to   ?: date('Y-m-d'),
    'camera_id' => $cameraId ?: 'all',
];
$excelUrl = "api/export_excel.php?" . http_build_query(array_filter($exportParams + ['direction' => $direction, 'search' => $search]));
$pdfUrl   = "api/export_pdf.php?" . http_build_query($exportParams);
$csvUrl   = "api/export_csv.php?" . http_build_query(array_filter($exportParams + ['direction' => $direction, 'search' => $search]));
$canExport = in_array($userRole, ['owner', 'developer'], true);

include __DIR__ . '/includes/header.php';
?>

<div class="k-page-header">
    <div>
        <div class="k-page-header__eyebrow"><?= __('hist_subtitle') ?></div>
        <h1 class="k-page-header__title"><?= __('hist_title') ?></h1>
    </div>
    <div class="k-page-header__actions">
        <?php if ($canExport): ?>
            <a href="<?= htmlspecialchars($excelUrl) ?>" class="k-btn k-btn--secondary k-btn--sm"><?= __('btn_download_excel') ?></a>
            <a href="<?= htmlspecialchars($pdfUrl) ?>" class="k-btn k-btn--secondary k-btn--sm">Laporan PDF</a>
        <?php endif; ?>
        <a href="<?= htmlspecialchars($csvUrl) ?>" class="k-btn k-btn--ghost k-btn--sm">CSV</a>
    </div>
</div>

<div class="k-panel" style="margin-bottom:12px">
    <div class="k-panel__body">
        <form method="GET" action="history.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
            <div>
                <label class="k-label" for="hFrom">Dari tanggal</label>
                <input type="date" id="hFrom" name="from" value="<?= e($from) ?>" class="k-input">
            </div>
            <div>
                <label class="k-label" for="hTo">Sampai tanggal</label>
                <input type="date" id="hTo" name="to" value="<?= e($to) ?>" class="k-input">
            </div>
            <div>
                <label class="k-label" for="hDir"><?= __('filter_direction') ?></label>
                <select id="hDir" name="direction" onchange="this.form.submit()" class="k-input">
                    <option value=""><?= __('all_directions') ?></option>
                    <option value="IN" <?= $direction === 'IN' ? 'selected' : '' ?>><?= __('dir_in_only') ?></option>
                    <option value="OUT" <?= $direction === 'OUT' ? 'selected' : '' ?>><?= __('dir_out_only') ?></option>
                </select>
            </div>
            <div>
                <label class="k-label" for="hCam"><?= __('filter_cctv_cam') ?></label>
                <select id="hCam" name="camera_id" onchange="this.form.submit()" class="k-input">
                    <option value="all"><?= __('all_cameras') ?></option>
                    <?php foreach ($cameras as $cam): ?>
                        <option value="<?= htmlspecialchars($cam['id']) ?>" <?= $cameraId === $cam['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cam['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="k-label" for="hSearch"><?= __('filter_search') ?></label>
                <input type="text" id="hSearch" name="search" value="<?= htmlspecialchars($search) ?>"
                       placeholder="<?= __('search_placeholder') ?>" class="k-input">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="k-btn k-btn--primary k-btn--sm" style="flex:1"><?= __('btn_search_data') ?></button>
                <a href="history.php" class="k-btn k-btn--ghost k-btn--sm"><?= __('btn_reset') ?></a>
            </div>
        </form>
    </div>
</div>

<div class="k-panel">
    <div class="k-panel__head">
        <div class="k-panel__title"><?= __('showing_records') ?> <?= number_format(count($records)) ?> <?= __('of_records') ?> <?= number_format($total) ?></div>
        <span class="k-stat-strip__meta">Halaman <?= $page ?> / <?= $totalPages ?></span>
    </div>

    <?php if (empty($records)): ?>
        <?php $emptyTitle = __('no_data_history'); $emptySub = 'Ubah rentang tanggal atau filter untuk melihat catatan lain.'; include __DIR__ . '/includes/empty_state.php'; ?>
    <?php else: ?>
    <div class="overflow-x-auto">
        <table class="k-table">
            <thead>
                <tr>
                    <th><?= __('th_visit_time') ?></th>
                    <th><?= __('th_cctv_name') ?></th>
                    <th><?= __('th_cross_direction') ?></th>
                    <th><?= __('th_guest_id') ?></th>
                    <th style="text-align:right"><?= __('th_ai_accuracy') ?></th>
                    <th><?= __('th_mode') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($records as $r): ?>
                <tr>
                    <td class="k-mono"><?= date('d/m/Y H:i:s', strtotime($r['event_timestamp'])) ?></td>
                    <td><?= htmlspecialchars($r['camera_name'] ?: 'CCTV') ?></td>
                    <td>
                        <span class="k-dir <?= $r['direction'] === 'IN' ? 'k-dir--in' : 'k-dir--out' ?>">
                            <?= $r['direction'] === 'IN' ? __('badge_in') : __('badge_out') ?>
                        </span>
                    </td>
                    <td class="k-mono" style="color:var(--k-text-muted)"><?= htmlspecialchars($r['track_id'] ?: '—') ?></td>
                    <td class="k-mono" style="text-align:right"><?= number_format($r['confidence'] * 100, 1) ?>%</td>
                    <td class="k-mono" style="color:var(--k-text-faint)"><?= htmlspecialchars($r['source_mode']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if ($totalPages > 1): ?>
        <div class="k-panel__head" style="border-top:1px solid var(--k-border);border-bottom:0">
            <?php
            $prevUrl = "history.php?" . http_build_query(array_merge($_GET, ['page' => max(1, $page - 1)]));
            $nextUrl = "history.php?" . http_build_query(array_merge($_GET, ['page' => min($totalPages, $page + 1)]));
            ?>
            <a href="<?= $page > 1 ? htmlspecialchars($prevUrl) : '#' ?>"
               class="k-btn k-btn--ghost k-btn--sm" <?= $page > 1 ? '' : 'aria-disabled="true" style="opacity:.45;pointer-events:none"' ?>>Sebelumnya</a>

            <div class="flex items-center gap-1">
                <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                    <?php $pUrl = "history.php?" . http_build_query(array_merge($_GET, ['page' => $p])); ?>
                    <a href="<?= htmlspecialchars($pUrl) ?>" class="k-btn <?= $p === $page ? 'k-btn--primary' : 'k-btn--ghost' ?> k-btn--sm"
                       style="min-width:30px;padding:6px 8px"><?= $p ?></a>
                <?php endfor; ?>
            </div>

            <a href="<?= $page < $totalPages ? htmlspecialchars($nextUrl) : '#' ?>"
               class="k-btn k-btn--ghost k-btn--sm" <?= $page < $totalPages ? '' : 'aria-disabled="true" style="opacity:.45;pointer-events:none"' ?>>Berikutnya</a>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
