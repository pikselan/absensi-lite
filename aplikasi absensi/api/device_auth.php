<?php
/**
 * Absensi Lite — Autentikasi perangkat ESP32 untuk REST API
 * Dipakai bersama oleh health, heartbeat, dan scan.
 *
 * Autentikasi: header X-Device-Id + X-Device-Token (utama),
 * atau field device_id/device_token di body JSON (cadangan).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/rate_limiter.php';

/** Kirim respons JSON lalu berhenti. */
function api_json(int $httpCode, array $payload): void
{
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Baca body JSON. Kembalikan array kosong jika body kosong. */
function api_read_json(): array
{
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (is_string($raw) && strlen($raw) > 8192) { api_json(413, ['success' => false, 'status' => 'payload_too_large']); }
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || substr(ltrim($raw), 0, 1) !== '{') {
        api_json(400, ['success' => false, 'status' => 'invalid', 'message' => 'Body harus berupa JSON yang valid.']);
    }
    return $data;
}

/** Ambil Device ID & Token dari header atau body. */
function api_device_credentials(array $body): array
{
    $deviceId = $_SERVER['HTTP_X_DEVICE_ID'] ?? ($body['device_id'] ?? '');
    $token = $_SERVER['HTTP_X_DEVICE_TOKEN'] ?? ($body['device_token'] ?? '');
    if (!is_string($deviceId) || !is_string($token) || strlen($deviceId)>64 || strlen($token)>128) { api_json(401, ['success'=>false, 'status'=>'unauthorized']); }
    return [trim($deviceId), trim($token)];
}

/**
 * Validasi perangkat & token. Kembalikan baris perangkat jika valid.
 * Berhenti dengan 401/403 jika tidak valid.
 */
function api_authenticate_device(array $body): array
{
    [$deviceId, $token] = api_device_credentials($body);

    if ($deviceId === '' || $token === '') {
        api_json(401, ['success' => false, 'status' => 'unauthorized', 'message' => 'Device ID dan Device Token wajib dikirim.']);
    }

    // Rate limit per perangkat.
    $max = (int) env('API_RATE_MAX', '120');
    $window = (int) env('API_RATE_WINDOW', '60');
    if (!rate_limit_hit('api_' . tenant_context()['slug'] . '_' . $deviceId, $max, $window)) {
        api_json(429, ['success' => false, 'status' => 'rate_limited', 'message' => 'Terlalu banyak request. Coba lagi nanti.']);
    }

    $stmt = get_db()->prepare('SELECT * FROM devices WHERE device_id = :did LIMIT 1');
    $stmt->execute([':did' => $deviceId]);
    $device = $stmt->fetch();

    if (!$device || !password_verify($token, $device['token_hash'])) {
        api_json(401, ['success' => false, 'status' => 'unauthorized', 'message' => 'Device ID atau Device Token salah.']);
    }

    if ((int) $device['is_active'] !== 1) {
        api_json(403, ['success' => false, 'status' => 'inactive_device', 'message' => 'Perangkat dinonaktifkan. Hubungi administrator.']);
    }

    return $device;
}

/** Perbarui waktu komunikasi terakhir perangkat (server time). */
function api_touch_device(int $deviceRowId, ?string $firmwareVersion = null): void
{
    try {
        if ($firmwareVersion !== null && $firmwareVersion !== '') {
            $stmt = get_db()->prepare(
                'UPDATE devices SET last_seen_at = NOW(), last_ip = :ip, firmware_version = :fw WHERE id = :id'
            );
            $stmt->execute([':ip' => client_ip(), ':fw' => substr($firmwareVersion, 0, 50), ':id' => $deviceRowId]);
        } else {
            $stmt = get_db()->prepare('UPDATE devices SET last_seen_at = NOW(), last_ip = :ip WHERE id = :id');
            $stmt->execute([':ip' => client_ip(), ':id' => $deviceRowId]);
        }
    } catch (Throwable $e) {
        throw $e; // Jangan mengakui heartbeat yang gagal disimpan.
    }
}

/** Waktu server saat ini dalam format ISO-8601 + zona waktu pengaturan. */
function api_server_time(): array
{
    $settings = get_db()->query('SELECT timezone FROM attendance_settings WHERE id = 1')->fetch();
    $tzName = $settings['timezone'] ?? APP_TIMEZONE;
    try {
        $tz = new DateTimeZone($tzName);
    } catch (Throwable $e) {
        $tz = new DateTimeZone(APP_TIMEZONE);
        $tzName = APP_TIMEZONE;
    }
    $now = new DateTime('now', $tz);
    return [
        'server_time' => $now->format('Y-m-d H:i:s'),
        'server_time_iso' => $now->format('c'),
        'timezone' => $tzName,
    ];
}
