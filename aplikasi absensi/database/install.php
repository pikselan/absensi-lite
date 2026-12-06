<?php
/** Instalasi CLI untuk database KOSONG. Tidak pernah drop/migrasi data. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/tenancy.php';
try {
    $tenant = tenant_context();
    $db = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $tenant['db_host'], $tenant['db_port'], $tenant['db_name']), $tenant['db_user'], $tenant['db_pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
    fwrite(STDOUT, 'Instansi: ' . $tenant['slug'] . ' (' . $tenant['name'] . ")\n");
    if ($db->query('SHOW TABLES')->fetchColumn() !== false) {
        throw new RuntimeException('Database tidak kosong. Installer menolak mengubah data. Gunakan database baru.');
    }
    fwrite(STDOUT, 'Username Admin: ');
    $username = trim((string) fgets(STDIN));
    fwrite(STDOUT, 'Email Admin: ');
    $email = trim((string) fgets(STDIN));
    fwrite(STDOUT, "Password Admin (minimal 12 karakter; input terlihat, gunakan terminal privat): ");
    $password = rtrim((string) fgets(STDIN), "\r\n");
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/D', $username) || strlen($email)>150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password)<12 || strlen($password)>72) {
        throw new RuntimeException('Username/email/password tidak valid. Tidak ada tabel dibuat.');
    }
    $sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__.'/schema.sql'));
    foreach (explode(';', $sql) as $statement) {
        if (trim($statement) !== '') { $db->exec($statement); }
    }
    $stmt = $db->prepare("INSERT INTO users (role_id,name,username,email,password_hash) VALUES ((SELECT id FROM roles WHERE name='admin'),?,?,?,?)");
    $stmt->execute([$username, $username, $email, password_hash($password, PASSWORD_DEFAULT)]);
    unset($password);
    fwrite(STDOUT, "Instalasi selesai. Login menggunakan akun Admin yang baru dibuat.\n");
} catch (Throwable $error) {
    fwrite(STDERR, "Instalasi gagal: " . $error->getMessage() . "\nDDL MySQL tidak dapat di-rollback. Jika parsial, periksa database dan gunakan database kosong baru.\n");
    exit(1);
}
