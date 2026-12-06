# Deployment dan operasional

Baca MULTI_TENANT.md untuk model tiga akun dan **upgrade aman**. Tidak ada akses VPS/domain/kredensial produksi pada sesi implementasi; deployment belum dilakukan.

## Prasyarat

PHP 8.2+ dengan PDO MySQL, JSON, session/password/random; MySQL 8.0+ atau MariaDB 10.6+ (InnoDB/utf8mb4); Apache 2.4+rewrite atau Nginx+PHP-FPM; TLS valid dan NTP. Browser pengguna membutuhkan akses internet untuk Tailwind CDN.

## Instalasi baru

1. Backup konfigurasi server sebelum mengganti document root. Siapkan satu DB platform kosong dan satu DB kosong per grup. Semua user/grant dibatasi database masing-masing.
2. Deploy isi `aplikasi absensi/` ke misalnya `/var/www/absensi`. Jangan mempublikasikan root repository/firmware.
3. Salin `.env.example` ke `.env` tanpa menimpa konfigurasi lama. Isi `CONTROL_DB_*`; set TENANTS_FILE ke registry privat di luar document root, berdasarkan `config/tenants.example.json`. Isi koneksi setiap grup. `APP_ENV=production`, `APP_DEBUG=0`.
4. `.env`/registry permission 640, milik deploy/grup PHP, tidak writable web worker. Kode read-only. Hanya `storage/rate_limits` writable oleh PHP, permission 700. Jangan chmod 777.
5. `php database/install-control.php` membuat Superadmin. `TENANT_ID=kantor-a php database/install.php` membuat Admin grup A; ulangi B. Semua installer CLI saja, menolak database berisi. Password ditanyakan (input terlihat; gunakan terminal privat), tidak ada password default.
6. Instalasi/migrasi memakai user DDL sementara yang dibatasi DB target. Runtime platform/grup hanya SELECT/INSERT/UPDATE, tidak DROP/ALTER/CREATE. Jangan gunakan root DB sebagai user aplikasi.
7. Konfigurasikan HTTPS/routing/proteksi internal. Login Superadmin atau Admin sesuai jenis login. Admin menambahkan anggota kemudian akun Anggota tertaut. Tetapkan zona waktu grup sebelum record pertama. Setiap perangkat wajib X-Tenant-Id selain Device ID/token.

## Upgrade versi lama

**Jangan pakai installer grup pada DB lama.** Maintenance → backup terverifikasi DB/config/registry → daftarkan DB lama sebagai grup → buat DB platform baru → `TENANT_ID=kode php database/migrate-roles.php --backup-confirmed` per grup → tautkan/aktifkan akun Anggota → uji → buka maintenance. Langkah lengkap, pemetaan role dan mode `.env` single-group ada di MULTI_TENANT.md. Jangan drop tabel untuk mengatasi error konflik. DDL tidak atomik; migrator resumable tetapi wajib backup.

## Apache

DocumentRoot `/var/www/absensi`, `AllowOverride All`, `Require all granted`. Aktifkan mod_rewrite/PHP-FPM dan `.htaccess` yang disertakan. Aturan memblokir dotfiles serta direktori config/includes/src/database/storage/docs/tests. Gunakan virtual host TLS, redirect HTTP di virtual host terpisah. Uji `apachectl configtest` sebelum reload.

## Nginx + PHP-FPM

Contoh digabung ke konfigurasi TLS Anda; sesuaikan domain/root/socket/sertifikat yang valid. Backup konfigurasi lama, uji `nginx -t` sebelum reload.

```nginx
server {
    listen 443 ssl;
    server_name DOMAIN_ANDA;
    root /var/www/absensi;
    index index.php;
    # ssl_certificate dan ssl_certificate_key: sertifikat valid milik Anda.
    client_max_body_size 1m;
    location ~ /\. { deny all; }
    location ~ ^/(config|includes|src|database|storage|docs|tests)(/|$) { deny all; }
    location ~ ^/api/(bootstrap|device_auth)\.php$ { deny all; }
    location ~* \.(sql|log|bak|ini|md)$ { deny all; }
    location / {
        rewrite ^/api/v1/device/(health|heartbeat)/?$ /api/v1/device/$1.php last;
        rewrite ^/api/v1/attendance/scan/?$ /api/v1/attendance/scan.php last;
        try_files $uri $uri/ =404;
    }
    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param HTTPS on;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
}
```

Reverse proxy: default TRUST_PROXY=0. Aktifkan hanya jika origin dibatasi ke proxy tepercaya dan proxy menimpa X-Forwarded-Proto, bukan meneruskan nilai klien. Jangan log token/header request. Aktifkan HSTS setelah TLS terverifikasi.

## Checklist sebelum produksi

- Semua grup: jumlah anggota/kartu/perangkat/record sebelum/sesudah migrasi tetap sama. Sampel histori/waktu cocok. Uji migrasi ulang idempoten di staging.
- Superadmin: login tanpa grup; ringkasan/Audit seluruh grup; masuk A, B, grup nonaktif; CRUD semua modul, CSV dan FK actor NULL/deskripsi audit benar. DB grup bermasalah ditandai tanpa membocorkan credential/error internal.
- Admin A/B pada profil browser terpisah: hanya DB masing-masing. Ubah tenant_id/id/filter URL/POST, CSV, reset password, role/member link: tidak dapat menjangkau grup lain, console platform atau membuat role superadmin.
- Anggota A1/A2/B1: login hanya jika aktif dan tertaut, profil/kartu/riwayat/total hanya pribadi. Ubah member_id/id/tenant_id/export: tidak memengaruhi identitas. POST ke personal ditolak; akses langsung semua halaman pengelolaan ditolak. Nonaktifkan akun/anggota atau ubah tautan: sesi berikutnya diperbarui/ditolak.
- Reset password mencabut sesi lama; perubahan role langsung berlaku. Sesi versi lama harus login ulang. Admin terakhir tidak bisa dihapus haknya. Superadmin pindah grup: submit form tab lama gagal CSRF, bukan memutasi grup baru.
- Token perangkat tampil sekali, refresh tidak menampilkan lagi; reset membatalkan token lama. Auth semua endpoint, termasuk X-Tenant-Id salah/kosong. ID/token A di B ditolak. Duplikasi Transaction ID antar grup independen.
- Scan bersamaan, retry setelah timeout, kartu asing/nonaktif, anggota nonaktif, jendela jam/terlambat, scan lintas kartu satu anggota, satu check-in/out per hari.
- Heartbeat 60 detik, offline >180 detik. Health/scan valid juga memperbarui last seen. Cocokkan waktu server, dashboard, laporan dan CSV.
- CSRF, XSS, formula CSV, expiry, limiter login/API, error DB umum, file privat `/.env`, `/config/tenants.json`, `/database/`, `/tests/`, `/storage/` ditolak 403/404.

## Pemeliharaan

Backup terenkripsi harian tiap DB grup **dan DB platform** memakai mysqldump --single-transaction dengan file kredensial terbatas (bukan password argumen CLI). Uji restore berkala dan terapkan retensi sesuai kebijakan. Dump/config backup jangan di Git/document root. Tidak ada penghapusan otomatis histori absensi.

Cron harian hanya untuk file limiter: `find /var/www/absensi/storage/rate_limits -type f -name '*.json' -mmin +1440 -delete`. Jangan menjalankan cleanup di seluruh repo. Gunakan OPcache, log rotation, memory_limit sesuai VPS (mis.128M), dan monitor TLS/latency. Limiter file ditujukan single server; ringkasan platform membuat koneksi per grup, sehingga ukur latency pada jumlah grup besar. Query laporan dipaginasi, CSV streaming; batasi periode data besar.

Akun Superadmin/credential recovery dikelola operator platform melalui prosedur privat server/DB dengan password_hash PHP (bukan password SQL mentah). Tidak ada pengelolaan akun platform oleh Admin grup atau tombol pemulihan palsu. Jangan menonaktifkan satu-satunya akun platform tanpa prosedur recovery teruji.
