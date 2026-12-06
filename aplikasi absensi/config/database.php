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
