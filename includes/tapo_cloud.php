<?php
/**
 * includes/tapo_cloud.php — Kamera Tapo lewat cloud TP-Link (tanpa port forwarding).
 *
 * Kamera disimpan dengan alamat khusus:  tapo-cloud://<device_id>?res=VGA
 * Worker AI di server membaca video dari jembatan lokal (vision/tapo_bridge.py):
 *   http://127.0.0.1:8700/stream/<device_id>.ts?res=VGA&k=<TAPO_BRIDGE_KEY>
 * yang menarik video LANGSUNG dari kamera lewat relay cloud TP-Link.
 */

if (!defined('KONTIVA_APP')) {
    http_response_code(403);
    exit;
}

const TAPO_URI_PREFIX = 'tapo-cloud://';

function tapo_bridge_key(): string {
    return trim((string)(getenv('TAPO_BRIDGE_KEY') ?: ''));
}

function tapo_bridge_enabled(): bool {
    return strlen(tapo_bridge_key()) >= 24;
}

function tapo_bridge_base(): string {
    $port = (int)(getenv('TAPO_BRIDGE_PORT') ?: 8700);
    return 'http://127.0.0.1:' . ($port > 0 ? $port : 8700);
}

function tapo_uri_is_cloud(string $uri): bool {
    return stripos($uri, TAPO_URI_PREFIX) === 0;
}

function tapo_valid_device_id(string $id): bool {
    return (bool)preg_match('/^[A-Za-z0-9]{8,80}$/', $id);
}

/** @return array{device_id:string,res:string}|null */
function tapo_parse_uri(string $uri): ?array {
    if (!tapo_uri_is_cloud($uri)) return null;
    $rest = substr($uri, strlen(TAPO_URI_PREFIX));
    [$id, $qs] = array_pad(explode('?', $rest, 2), 2, '');
    if (!tapo_valid_device_id($id)) return null;
    parse_str($qs, $q);
    $res = strtoupper((string)($q['res'] ?? 'VGA')) === 'HD' ? 'HD' : 'VGA';
    return ['device_id' => $id, 'res' => $res];
}

function tapo_build_uri(string $deviceId, string $res = 'VGA'): string {
    return TAPO_URI_PREFIX . $deviceId . '?res=' . ($res === 'HD' ? 'HD' : 'VGA');
}

/** Alamat yang dibaca worker (hanya di server; berisi kunci jembatan). */
function tapo_resolve_uri(string $uri): string {
    $p = tapo_parse_uri($uri);
    if ($p === null || !tapo_bridge_enabled()) return $uri;
    return tapo_bridge_base() . '/stream/' . $p['device_id'] . '.ts?res=' . $p['res'] . '&k=' . rawurlencode(tapo_bridge_key());
}

/**
 * Panggil jembatan Tapo lokal.
 * @return array{http:int, data:array}
 */
function tapo_bridge_call(string $method, string $path, ?array $body = null, int $timeoutSec = 30): array {
    if (!tapo_bridge_enabled()) {
        return ['http' => 503, 'data' => ['ok' => false, 'message' => 'Fitur kamera Tapo cloud belum diaktifkan di server.']];
    }
    $ch = curl_init(tapo_bridge_base() . $path);
    $headers = ['X-Bridge-Key: ' . tapo_bridge_key(), 'Accept: application/json'];
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT_MS => 1500,
        CURLOPT_TIMEOUT => $timeoutSec,
        CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        $headers[] = 'Content-Type: application/json';
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false || $code === 0) {
        return ['http' => 503, 'data' => ['ok' => false, 'message' => 'Layanan kamera Tapo di server sedang tidak berjalan. Hubungi Tim IT.']];
    }
    $data = json_decode((string)$raw, true);
    return ['http' => $code, 'data' => is_array($data) ? $data : ['ok' => false, 'message' => 'Respons tidak valid dari layanan Tapo.']];
}

/** Alamat sumber kamera yang dipakai worker: Tapo cloud, host "resto", atau apa adanya. */
function camera_resolve_source_uri(string $uri): string {
    if (tapo_uri_is_cloud($uri)) return tapo_resolve_uri($uri);
    if (function_exists('resto_resolve_uri')) return resto_resolve_uri($uri);
    return $uri;
}
