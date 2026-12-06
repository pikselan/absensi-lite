<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../src/RoleMigration.php';
if (!in_array('--backup-confirmed',$argv,true)) {
    fwrite(STDERR,"Wajib maintenance + backup terverifikasi. Jalankan TENANT_ID=kode php database/migrate-roles.php --backup-confirmed setelah backup. Tidak ada perubahan dilakukan.\n"); exit(1);
}
try {
    $tenant = tenant_context();
    fwrite(STDOUT,'Target grup: '.$tenant['slug'].' / '.$tenant['db_name']."\n");
    $result = migrate_group_roles(get_db());
    fwrite(STDOUT,json_encode($result,JSON_UNESCAPED_UNICODE)."\nSesi lama harus login ulang. Akun legacy non-admin perlu ditautkan ke anggota lalu diaktifkan oleh Admin.\n");
} catch (Throwable $error) {
    fwrite(STDERR,'Migrasi gagal: '.$error->getMessage()."\nDDL tidak atomik; periksa error dan jalankan ulang setelah diperbaiki. Jangan hapus data produksi.\n"); exit(1);
}
