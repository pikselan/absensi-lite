<?php
/**
 * Absensi Lite — Konfigurasi aplikasi
 * PHP Native, tanpa framework. Semua konfigurasi dibaca dari file .env.
 */

declare(strict_types=1);

// --- Muat file .env (parser sederhana, tanpa dependensi) -------------------
(function (): void {
    $envFile = __DIR__ . '/../.env';
    if (!is_file($envFile)) {
        return;
    }
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        // Hapus tanda kutip di sekeliling nilai.
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[strlen($value) - 1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
})();

function env(string $key, string $default = ''): string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }
    return $value;
}

// --- Konstanta aplikasi -----------------------------------------------------
define('APP_NAME', env('APP_NAME', 'Absensi Lite'));
define('APP_ENV', env('APP_ENV', 'production'));
define('APP_DEBUG', env('APP_DEBUG', '0') === '1');
define('APP_TIMEZONE', env('APP_TIMEZONE', 'Asia/Jakarta'));
define('SESSION_LIFETIME', (int) env('SESSION_LIFETIME', '28800'));
define('DEVICE_OFFLINE_AFTER', (int) env('DEVICE_OFFLINE_AFTER', '180'));

// Zona waktu aplikasi (dipakai untuk tampilan & aturan absensi).
date_default_timezone_set(APP_TIMEZONE);

// --- Penanganan error: jangan bocorkan detail internal ke pengguna ---------
if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

set_exception_handler(function (Throwable $error): void {
    error_log((string) $error);
    http_response_code(500);
    if (defined('DEVICE_API')) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'status' => 'server_error', 'message' => 'Terjadi kesalahan sistem.']);
    } else { echo 'Terjadi kesalahan sistem. Hubungi administrator.'; }
});
if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
}
ini_set('session.use_strict_mode', '1');
// --- Keamanan session -------------------------------------------------------
if (!defined('DEVICE_API') && PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (env('TRUST_PROXY', '0') === '1' && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}
