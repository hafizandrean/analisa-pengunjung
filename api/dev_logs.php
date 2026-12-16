<?php
/**
 * api/dev_logs.php — Log sistem dengan filter & pagination (Developer only)
 */
define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
require_role('developer');

try {
    $pdo    = getDBConnection();
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

    $page     = max(1, (int)($_GET['page'] ?? 1));
    $pageSize = min(100, max(10, (int)($_GET['page_size'] ?? 20)));
    $level    = strtoupper($_GET['level']  ?? '');
    $sumber   = strtolower($_GET['sumber'] ?? '');
    $search   = trim($_GET['search']       ?? '');
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo   = $_GET['date_to']   ?? '';

    $where  = [];
    $params = [];

    $validLevels  = ['INFO', 'WARNING', 'ERROR'];
    $validSumbers = ['cv', 'api', 'db', 'auth', 'system'];

    if ($level && in_array($level, $validLevels)) {
        $where[] = 'level = ?';
        $params[] = $level;
    }
    if ($sumber && in_array($sumber, $validSumbers)) {
        $where[] = 'sumber = ?';
        $params[] = $sumber;
    }
    if ($search) {
        $where[] = 'pesan LIKE ?';
        $params[] = '%' . $search . '%';
    }
    if ($dateFrom && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $dateExpr = $driver === 'sqlite' ? "strftime('%Y-%m-%d', timestamp)" : "DATE(timestamp)";
        $where[]  = "{$dateExpr} >= ?";
        $params[] = $dateFrom;
    }
    if ($dateTo && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $dateExpr = $driver === 'sqlite' ? "strftime('%Y-%m-%d', timestamp)" : "DATE(timestamp)";
        $where[]  = "{$dateExpr} <= ?";
        $params[] = $dateTo;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $total = (int)$pdo->prepare("SELECT COUNT(*) FROM log_sistem {$whereSql}")
        ->execute($params) ? $pdo->prepare("SELECT COUNT(*) FROM log_sistem {$whereSql}")->execute($params) : 0;

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM log_sistem {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $offset = ($page - 1) * $pageSize;
    $dataStmt = $pdo->prepare(
        "SELECT id, timestamp, level, sumber, pesan
         FROM log_sistem {$whereSql}
         ORDER BY timestamp DESC
         LIMIT {$pageSize} OFFSET {$offset}"
    );
    $dataStmt->execute($params);
    $logs = $dataStmt->fetchAll();

    json_response([
        'ok'   => true,
        'data' => [
            'items'       => $logs,
            'total'       => $total,
            'page'        => $page,
            'page_size'   => $pageSize,
            'total_pages' => (int)ceil($total / $pageSize),
        ]
    ]);
} catch (Exception $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 500);
}
