<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../src/CardHistoryMigration.php';
if (!in_array('--backup-confirmed',$argv,true)) {
    fwrite(STDERR,"Aktifkan maintenance dan backup database terlebih dahulu. Setelah backup diverifikasi, jalankan php database/migrate-card-history.php --backup-confirmed. Opsi ini tidak membuat backup otomatis. Tidak ada data diubah.\n"); exit(1);
}
try {
    $db = get_db();
    $sql = preg_replace('/^--.*$/m','',file_get_contents(__DIR__.'/card-history.sql'));
    $db->exec($sql);
    $count = baseline_card_history($db);
    fwrite(STDOUT,"Migrasi selesai: $count kartu lama dicatat. Data anggota, kartu dan absensi lama tidak diubah. Menjalankan ulang tidak menggandakan catatan.\n");
} catch (Throwable $error) {
    fwrite(STDERR,'Migrasi gagal: '.$error->getMessage()."\nDDL MySQL tidak atomik. Periksa kegagalan sebelum mengulang; jangan menghapus data produksi.\n"); exit(1);
}
