<?php
/**
 * API Endpoint: /api/cameras.php
 * Mendukung:
 * - GET: Mengambil daftar kamera CCTV
 * - POST: Menambah kamera baru atau memperbarui koordinat garis virtual
 */

define('KONTIVA_APP', true);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
$authUser = require_role(['owner', 'kasir', 'developer']);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'];

    // Restoran (owner/kasir) boleh menambah, menghapus & mengatur garis kamera sendiri.
    // Mengubah alamat sumber kamera (update_source) khusus Tim IT.
    $peekInput = ($method === 'POST') ? (json_decode((string)file_get_contents('php://input'), true) ?: []) : [];
    if ($method === 'POST' && ($peekInput['action'] ?? '') === 'update_source' && ($authUser['role'] ?? '') !== 'developer') {
        http_response_code(403);
        echo json_encode(['error' => 'Alamat sumber kamera hanya dapat diubah oleh Tim IT.']);
        exit;
    }

    if ($method === 'GET') {
        $stmt = $pdo->query("SELECT * FROM cameras ORDER BY created_at ASC");
        $cameras = $stmt->fetchAll();

        // Decode json line_coords
        foreach ($cameras as &$cam) {
            $cam['line_coords_obj'] = json_decode($cam['line_coords'], true) ?: [
                'x1' => 100, 'y1' => 360, 'x2' => 1180, 'y2' => 360,
                'direction_in' => 'down', 'offset' => 30
            ];
            // Samarkan password RTSP/HTTP; source_uri asli TIDAK dikirim ke browser
            // (worker Python mengambilnya lewat cv_config.php yang dilindungi API key).
            $masked = preg_replace('#://([^:/@]+):([^/]*)@#', '://$1:***@', (string)$cam['source_uri']);
            $cam['masked_uri'] = $masked;
            $cam['source_uri'] = $masked;
        }
        unset($cam);

        echo json_encode($cameras);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON']);
            exit;
        }

        $action = $input['action'] ?? 'update_line';

        if ($action === 'update_line') {
            $cameraId = $input['camera_id'] ?? null;
            $lineCoords = $input['line_coords'] ?? null;

            if (!$cameraId || !$lineCoords) {
                http_response_code(422);
                echo json_encode(['error' => 'camera_id and line_coords required']);
                exit;
            }

            // Validasi ketat: hanya angka & arah yang dikenal yang boleh disimpan
            // (mencegah XSS tersimpan dan crash worker karena nilai non-angka).
            if (is_string($lineCoords)) {
                $lineCoords = json_decode($lineCoords, true);
            }
            if (!is_array($lineCoords)) {
                http_response_code(422);
                echo json_encode(['error' => 'Format koordinat garis tidak valid']);
                exit;
            }
            $clean = [];
            foreach (['x1', 'y1', 'x2', 'y2'] as $k) {
                if (!isset($lineCoords[$k]) || !is_numeric($lineCoords[$k])) {
                    http_response_code(422);
                    echo json_encode(['error' => "Koordinat {$k} wajib berupa angka"]);
                    exit;
                }
                $clean[$k] = max(0, min(4096, (int)round((float)$lineCoords[$k])));
            }
            $dir = strtolower((string)($lineCoords['direction_in'] ?? 'down'));
            $clean['direction_in'] = in_array($dir, ['down', 'up', 'left', 'right'], true) ? $dir : 'down';
            if (isset($lineCoords['offset']) && is_numeric($lineCoords['offset'])) {
                $clean['offset'] = max(5, min(200, (int)$lineCoords['offset']));
            } else {
                // Pertahankan offset yang sudah tersimpan bila editor tidak mengirimkannya
                $old = $pdo->prepare("SELECT line_coords FROM cameras WHERE id = ?");
                $old->execute([$cameraId]);
                $oldCoords = json_decode((string)$old->fetchColumn(), true);
                $clean['offset'] = (is_array($oldCoords) && isset($oldCoords['offset']) && is_numeric($oldCoords['offset']))
                    ? max(5, min(200, (int)$oldCoords['offset']))
                    : 35;
            }
            $lineJson = json_encode($clean);

            $stmt = $pdo->prepare("UPDATE cameras SET line_coords = ? WHERE id = ?");
            $stmt->execute([$lineJson, $cameraId]);

            echo json_encode(['success' => true, 'message' => 'Koordinat garis virtual berhasil diperbarui']);
            exit;
        }

        if ($action === 'create_camera') {
            $id = 'cam-' . bin2hex(random_bytes(6));
            $name = trim((string)($input['name'] ?? '')) ?: 'Kamera CCTV Baru';
            $location = trim((string)($input['location'] ?? '')) ?: 'Area Restoran';
            $sourceType = trim((string)($input['source_type'] ?? 'RTSP')) ?: 'RTSP';
            $sourceUri = trim((string)($input['source_uri'] ?? ''));
            if ($sourceUri === '') {
                http_response_code(422);
                echo json_encode(['error' => 'Alamat sumber kamera (source_uri) wajib diisi']);
                exit;
            }
            if (in_array($sourceType, ['RTSP', 'HTTP_STREAM'], true) && !parse_url($sourceUri, PHP_URL_HOST)) {
                http_response_code(422);
                echo json_encode(['error' => 'Alamat IP atau URL kamera tidak valid']);
                exit;
            }
            $lineCoords = json_encode([
                'x1' => 100, 'y1' => 360, 'x2' => 1180, 'y2' => 360,
                'direction_in' => 'down', 'offset' => 30
            ]);

            $stmt = $pdo->prepare("INSERT INTO cameras (id, name, location, source_type, source_uri, line_coords) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$id, $name, $location, $sourceType, $sourceUri, $lineCoords]);

            echo json_encode(['success' => true, 'id' => $id, 'message' => 'Kamera berhasil ditambahkan']);
            exit;
        }

        if ($action === 'delete_camera') {
            $cameraId = $input['camera_id'] ?? null;
            if (!$cameraId) {
                http_response_code(422);
                echo json_encode(['error' => 'camera_id required']);
                exit;
            }
            $stmt = $pdo->prepare("DELETE FROM cameras WHERE id = ?");
            $stmt->execute([$cameraId]);

            // Jika kamera yang dihapus sedang aktif distreaming oleh worker, hentikan / jeda worker
            // Multi-kamera: hentikan hanya worker milik kamera ini (port-nya sendiri)
            $visionBase = getCameraVisionUrl((string)$cameraId);
            $liveStatus = fetchLiveWorkerStatus($visionBase, 1000);
            if ($liveStatus['reachable'] && ($liveStatus['camera_id'] === $cameraId || $liveStatus['camera_id'] === '')) {
                $endpoint = (!isProductionEnv() && getenv('VISION_ALLOW_LOCAL_EXEC') !== '0') ? '/shutdown' : '/pause';
                $ch = curl_init("{$visionBase}{$endpoint}");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 1);
                @curl_exec($ch);
                curl_close($ch);
            }

            releaseCameraVisionPort((string)$cameraId);

            echo json_encode(['success' => true, 'message' => 'Kamera berhasil dihapus']);
            exit;
        }

        if ($action === 'update_source') {
            $cameraId = trim((string)($input['camera_id'] ?? ''));
            $sourceUri = trim((string)($input['source_uri'] ?? ''));
            // "***" = pakai sandi lama (sandi tidak pernah dikirim ke browser)
            if ($cameraId !== '' && str_contains($sourceUri, ':***@')) {
                $oldStmt = $pdo->prepare("SELECT source_uri FROM cameras WHERE id = ?");
                $oldStmt->execute([$cameraId]);
                $oldUri = (string)($oldStmt->fetchColumn() ?: '');
                if (preg_match('#://[^:/@]*:([^/]*)@#', $oldUri, $pm)) {
                    $sourceUri = str_replace(':***@', ':' . $pm[1] . '@', $sourceUri);
                }
            }
            if ($cameraId === '' || $sourceUri === '' || strlen($sourceUri) > 500 || str_contains($sourceUri, ':***@')
                || !preg_match('#^(rtsp|rtsps|http|https)://#i', $sourceUri) || !parse_url($sourceUri, PHP_URL_HOST)
                || preg_match('/[\s<>"\']/', $sourceUri)) {
                http_response_code(422);
                echo json_encode(['error' => 'Alamat kamera tidak valid. Contoh: rtsp://user:sandi@resto:35554/stream2']);
                exit;
            }
            $stmt = $pdo->prepare("UPDATE cameras SET source_uri = ? WHERE id = ?");
            $stmt->execute([$sourceUri, $cameraId]);
            if ($stmt->rowCount() === 0 && !$pdo->query("SELECT 1 FROM cameras WHERE id = " . $pdo->quote($cameraId))->fetchColumn()) {
                http_response_code(404);
                echo json_encode(['error' => 'Kamera tidak ditemukan']);
                exit;
            }
            echo json_encode(['success' => true, 'message' => 'Alamat kamera diperbarui. Worker menyambung ulang dalam ±1 menit.']);
            exit;
        }

        if ($action === 'toggle_camera') {
            $cameraId = $input['camera_id'] ?? null;
            if (!$cameraId) {
                http_response_code(422);
                echo json_encode(['error' => 'camera_id required']);
                exit;
            }
            $stmt = $pdo->prepare("UPDATE cameras SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?");
            $stmt->execute([$cameraId]);
            echo json_encode(['success' => true, 'message' => 'Status koneksi kamera berhasil diperbarui']);
            exit;
        }
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
