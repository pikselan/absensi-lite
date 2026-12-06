<?php
/**
 * Absensi Lite — Koneksi database PDO (MySQL/MariaDB)
 * Selalu gunakan prepared statements untuk query berparameter.
 */

declare(strict_types=1);

require_once __DIR__ . '/tenancy.php';

function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $tenant = tenant_context();
    $host = $tenant['db_host'];
    $port = $tenant['db_port'];
    $name = $tenant['db_name'];
    $user = $tenant['db_user'];
    $pass = $tenant['db_pass'];

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false, // prepared statement asli (lebih aman)
        ]);
    } catch (PDOException $e) {
        error_log('Koneksi database gagal: ' . $e->getMessage());
        throw new RuntimeException("Database tidak tersedia.", 0, $e);
    }

    $settings = $pdo->query('SELECT timezone FROM attendance_settings WHERE id = 1')->fetch();
    $zone = $settings['timezone'] ?? APP_TIMEZONE;
    date_default_timezone_set($zone);
    $offset = (new DateTimeImmutable('now'))->format('P');
    $pdo->exec('SET time_zone = ' . $pdo->quote($offset));
    return $pdo;
}

/** Platform credentials are server-side only and never selected by group input. */
function get_control_db(): PDO
{
    static $db = null;
    if ($db instanceof PDO) { return $db; }
    if (env('CONTROL_DB_NAME') === '' || !preg_match('/^[A-Za-z0-9_]+$/D', env('CONTROL_DB_NAME'))) {
        throw new RuntimeException('Database platform belum dikonfigurasi.');
    }
    $db = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', env('CONTROL_DB_HOST','127.0.0.1'), env('CONTROL_DB_PORT','3306'), env('CONTROL_DB_NAME')), env('CONTROL_DB_USER'), env('CONTROL_DB_PASS'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $offset = (new DateTimeImmutable('now',new DateTimeZone(APP_TIMEZONE)))->format('P');
    $db->exec('SET time_zone = '.$db->quote($offset));
    return $db;
}

/** Separate read-only connection for platform overview; does not change request's group context. */
function inspect_group_db(array $tenant): PDO
{
    if (PHP_SAPI !== 'cli' && (!function_exists('is_superadmin') || !is_superadmin())) { throw new RuntimeException('Akses platform diperlukan.'); }
    return new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $tenant['db_host'],$tenant['db_port'],$tenant['db_name']), $tenant['db_user'],$tenant['db_pass'], [PDO::ATTR_TIMEOUT=>3,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
}
