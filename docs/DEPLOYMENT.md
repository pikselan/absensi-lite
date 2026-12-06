# Instalasi dan deployment

## Prasyarat

- PHP 8.2+ dengan `pdo_mysql`, JSON, session, random, password hashing.
- MySQL 8.0+ atau MariaDB 10.6+, InnoDB, utf8mb4.
- Apache 2.4 + mod_rewrite (AllowOverride All) **atau** Nginx + PHP-FPM.
- Domain, TLS valid, waktu VPS sinkron NTP. Tailwind CDN memerlukan internet pada browser pengguna.
- Repo tidak berisi akses SSH/domain/database produksi. Deployment aktual harus dilakukan di VPS yang tersedia, bukan dianggap sudah selesai.

## Upgrade fitur Anggota & Kartu pada database lama

Jangan mengulang installer. Ikuti docs/MEMBERS_AND_CARDS.md: maintenance, backup dan uji restore, jalankan `php database/migrate-card-history.php --backup-confirmed` dengan kredensial migrasi terbatas, verifikasi data/riwayat, lalu buka maintenance. Opsi itu tidak membuat backup otomatis. Tidak ada migrasi produksi yang dijalankan dari sandbox.

## Database dan konfigurasi

1. Backup database, `.env`, serta konfigurasi web server lama sebelum mengganti aplikasi. Simpan backup di luar document root, akses terbatas. Uji restore di database terpisah.
2. Buat database kosong dengan utf8mb4. Buat user instalasi yang hanya berhak pada database tersebut. **Jangan menjalankan installer pada database produksi yang sudah berisi tabel.**
3. Salin isi root repository ke path aplikasi, misalnya `/var/www/absensi` (file `index.php` langsung di path tersebut), termasuk `.htaccess`. Jangan menyalin `.git`, `.cache`, `.env` lokal, atau backup ke server publik; pertahankan `.env` produksi yang sudah ada. Folder `firmware_esp32/` sebaiknya tidak ikut paket deploy; jika ada di server, wajib diblokir dari HTTP.
4. `cp .env.example .env`; isi DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS; pilih APP_TIMEZONE. `APP_ENV=production`, `APP_DEBUG=0`.
5. `chmod 640 .env`; pemilik deploy, grup PHP-FPM. Kode read-only bagi web worker, hanya `storage/rate_limits` writable (`chmod 700`, pemilik web worker). Jangan gunakan chmod 777.
6. Dari root aplikasi (lokasi `index.php`): `php database/install.php`. Installer meminta akun Owner, memvalidasi input, dan menolak database tidak kosong. Input password terlihat: gunakan terminal privat. DDL MySQL tidak atomik; bila gagal parsial, inspeksi database uji dan gunakan database kosong baru, jangan menghapus data produksi.
7. Setelah instalasi, gunakan akun DB runtime dengan SELECT, INSERT, UPDATE pada database aplikasi; tidak perlu DROP/ALTER/CREATE. Installer bukan migrator. Untuk perubahan skema berikutnya gunakan migrasi terencana dan backup.
8. Tentukan zona waktu website di Pengaturan **sebelum transaksi pertama**. Waktu tersimpan sebagai DATETIME zona sistem terpilih. Setelah ada transaksi, perubahan zona waktu ditolak untuk menghindari kerusakan interpretasi histori; migrasi zona waktu butuh konversi data terencana. Jendela jam hanya mendukung hari yang sama, tidak melewati tengah malam, tidak tumpang-tindih.

## Apache

DocumentRoot `/var/www/absensi`, `AllowOverride All`, `Require all granted`. Aktifkan rewrite dan PHP-FPM. `.htaccess` yang disertakan menolak akses internal/dotfiles serta memetakan endpoint tanpa `.php`. Gunakan virtual host HTTPS; redirect HTTP ke HTTPS di virtual host terpisah. Document root kini menunjuk root aplikasi/repository (lokasi `index.php`), bukan subfolder lama. Pastikan `.git`, direktori internal, dan `firmware_esp32/` diblokir dari HTTP.

## Nginx + PHP-FPM

Gabungkan contoh berikut ke blok server TLS yang sudah dikonfigurasi sertifikatnya. Sesuaikan domain/root/socket PHP. Backup konfigurasi lama sebelum mengubahnya. Tidak disertakan sertifikat atau domain fiktif yang dianggap aktif.

```nginx
server {
    listen 443 ssl;
    server_name DOMAIN_ANDA;
    root /var/www/absensi;
    index index.php;
    # ssl_certificate dan ssl_certificate_key: gunakan sertifikat valid Anda.
    client_max_body_size 1m;

    location ~ /\. { deny all; }
    location ~ ^/(config|includes|src|database|storage|docs|tests|firmware_esp32)(/|$) { deny all; }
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

Uji `nginx -t` atau `apachectl configtest` sebelum reload, jangan restart membabi buta. HTTPS redirect dapat disiapkan pada blok port 80 terpisah. Endpoint `.php` langsung juga tetap dilindungi autentikasi.

Reverse proxy: default `TRUST_PROXY=0`. Hanya aktifkan jika origin dibatasi firewall ke proxy tepercaya dan proxy **menimpa** X-Forwarded-Proto. Jangan percaya header dari internet langsung. Jangan log header/token request. Aktifkan HSTS setelah TLS teruji.

## Verifikasi pasca-deploy (wajib)

- Login Owner; buat Admin, Operator, Viewer. Pastikan akses menu dan POST langsung dibatasi.
- Di menu Anggota & Kartu, daftarkan anggota bersama kartu pertamanya; lengkapi anggota lama tanpa kartu; tambah kartu; ganti kartu hilang/rusak dengan alasan. Pastikan kartu lama nonaktif/tidak dapat diaktifkan ulang, kartu baru dikenali, serta riwayat menyimpan nomor lama/baru, waktu dan petugas. Uji role Owner/Admin/Operator/Viewer dan POST cards.php lama (405).
- Daftarkan perangkat; salin token sekali; refresh memastikan token tidak tampil lagi; reset memastikan token lama ditolak.
- Uji ketiga endpoint sesuai API.md lewat HTTPS. Uji retry ID sama, konflik UID/perangkat lain, kartu asing/nonaktif, anggota nonaktif, dan dua scan bersamaan.
- Uji jendela jam, keterlambatan, hanya satu check-in/out/hari, dan duplikat lintas kartu milik anggota sama.
- Heartbeat setiap 60 detik: online; hentikan >180 detik: offline. Health/scan ikut memperbarui last seen.
- Cocokkan tanggal/waktu record, dashboard, filter, rekap dan CSV. Coba nama `=1+1` untuk memastikan CSV aman.
- Pastikan `/.env`, `/database/schema.sql`, `/storage/`, `/includes/auth.php` dan `/tests/unit.php`, `/.git/config`, dan `/firmware_esp32/README.md` menghasilkan 403/404.
- Uji expiry sesi, akun nonaktif, perubahan role, CSRF, escaping HTML, rate limit, dan error DB tanpa detail internal.

## Pemeliharaan

- Backup terenkripsi harian menggunakan `mysqldump --single-transaction`, kredensial via file konfigurasi terlindungi (bukan argumen CLI). Uji restore berkala. Jangan taruh dump di Git/document root.
- Batasi retensi audit/absensi sesuai kebijakan organisasi; tidak ada penghapusan otomatis data absensi.
- Bersihkan file limiter kedaluwarsa melalui cron harian: `find /var/www/absensi/storage/rate_limits -type f -name '*.json' -mmin +1440 -delete`. Jalankan hanya di path tersebut, jangan seluruh repository.
- Aktifkan OPcache, log rotation, PHP memory_limit yang sesuai (mis. 128M), dan HTTPS monitoring. Pembacaan daftar menggunakan pagination; query tanggal memakai range index. CSV ditulis baris per baris, rekap menggunakan pagination. Batasi periode untuk data besar.
- Lock transaksi scan singkat pada singleton pengaturan menjamin serialisasi lintas perangkat untuk VPS kecil. Untuk volume besar ukur latency sebelum memperluas sistem. Limiter file ditujukan satu server, bukan multi-node.
