<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
try {
    $db = get_control_db();
    if ($db->query('SHOW TABLES')->fetchColumn() !== false) { throw new RuntimeException('DB platform harus kosong. Tidak ada tabel diubah.'); }
    fwrite(STDOUT,"Membuat Superadmin platform (bukan akun grup).\nUsername: "); $username = trim((string) fgets(STDIN));
    fwrite(STDOUT,'Email: '); $email = trim((string) fgets(STDIN));
    fwrite(STDOUT,'Password 12–72 byte (input terlihat; gunakan terminal privat): '); $password = rtrim((string) fgets(STDIN),"\r\n");
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/D',$username) || strlen($email)>150 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<12 || strlen($password)>72) { throw new RuntimeException('Data akun tidak valid.'); }
    $sql = preg_replace('/^--.*$/m','',file_get_contents(__DIR__.'/control-schema.sql'));
    foreach (explode(';',$sql) as $statement) { if (trim($statement) !== '') { $db->exec($statement); } }
    $db->prepare('INSERT INTO platform_users (name,username,email,password_hash) VALUES (?,?,?,?)')->execute([$username,$username,$email,password_hash($password,PASSWORD_DEFAULT)]);
    unset($password);
    fwrite(STDOUT,"Selesai. Pilih jenis login Superadmin, tanpa kode grup.\n");
} catch (Throwable $error) { fwrite(STDERR,'Gagal: '.$error->getMessage()."\nDDL MySQL tidak atomik. Periksa instalasi parsial tanpa menghapus data produksi.\n"); exit(1); }
