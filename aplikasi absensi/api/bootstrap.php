<?php
declare(strict_types=1);
define('DEVICE_API', true);
require_once __DIR__ . '/device_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    api_json(405, ['success' => false, 'status' => 'method_not_allowed', 'message' => 'Gunakan POST.']);
}
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (env('TRUST_PROXY', '0') === '1' && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (!$https && APP_ENV !== 'local') {
    api_json(426, ['success' => false, 'status' => 'https_required', 'message' => 'Gunakan HTTPS.']);
}
if (!rate_limit_hit('api_ip_' . client_ip(), 240, 60)) {
    header('Retry-After: 60');
    api_json(429, ['success' => false, 'status' => 'rate_limited', 'message' => 'Terlalu banyak request.']);
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    api_json(415, ['success' => false, 'status' => 'invalid_content_type', 'message' => 'Gunakan application/json.']);
}
$body = api_read_json();
// Routing wajib sebelum query/auth; token diverifikasi di DB instansi tersebut.
$tenantId = $_SERVER['HTTP_X_TENANT_ID'] ?? null;
if (!valid_tenant_slug($tenantId)) {
    api_json(401, ['success'=>false, 'status'=>'unauthorized', 'message'=>'Kredensial instansi/perangkat tidak valid.']);
}
try { tenant_context($tenantId); }
catch (DomainException $error) { api_json(401, ['success'=>false, 'status'=>'unauthorized', 'message'=>'Kredensial instansi/perangkat tidak valid.']); }
$device = api_authenticate_device($body);
if (isset($body['firmware_version']) && (!is_string($body['firmware_version']) || strlen($body['firmware_version']) > 50)) {
    api_json(422, ['success' => false, 'status' => 'invalid', 'message' => 'Versi firmware tidak valid.']);
}
api_touch_device((int) $device['id'], $body['firmware_version'] ?? null);
