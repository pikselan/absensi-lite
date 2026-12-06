# Absensi Lite — Sistem Absensi Online

Website dan backend REST API PHP Native + MySQL/MariaDB untuk perangkat pembaca RFID ESP32.

## Folder proyek

- **Root repository (`/`)** — seluruh file website, API, skema database, installer CLI, pengujian, dan dokumentasi.
- **[`firmware_esp32/`](firmware_esp32/)** — disiapkan untuk tahap terpisah; firmware belum dikerjakan.

## Fitur yang diimplementasikan

- Login Owner/Admin/Operator/Viewer, RBAC, session, CSRF, password hashing.
- Dashboard dengan pembaruan Fetch, ringkasan kehadiran, monitoring online/offline.
- Menu **Anggota & Kartu**: daftar anggota beserta kartu pertama, kelola kartu tambahan, penggantian kartu hilang/rusak, dan riwayat perubahan lengkap tanpa menimpa absensi lama.
- Registrasi perangkat dengan token acak yang di-hash dan ditampilkan sekali, reset token.
- API health/heartbeat/scan berautentikasi, JSON/HTTPS, rate limit.
- Mesin absensi dengan transaksi DB, retry idempoten, validasi kartu/anggota/jam, duplikat dan keterlambatan.
- Riwayat dengan filter, rekap berhalaman, ekspor CSV, pengaturan, pengguna, audit log.

## Mulai menggunakan

Memerlukan PHP 8.2+, PDO MySQL, MySQL 8/MariaDB 10.6+, serta Apache/Nginx dengan HTTPS.

1. Buat database **kosong** dan user DB terbatas.
2. Dari root repository, salin `.env.example` menjadi `.env`, isi konfigurasi privat.
3. Jalankan `php database/install.php` untuk skema dan Owner pertama. Installer tidak menghapus atau menimpa database yang sudah berisi tabel.
4. Konfigurasikan document root ke root aplikasi/repository ini (lokasi `index.php`). Pastikan `.git`, file konfigurasi privat, direktori internal, dan `firmware_esp32/` tidak dapat diakses lewat HTTP. Aktifkan aturan proteksi internal dan routing API.
5. Login, tentukan zona waktu/jam sebelum transaksi pertama, tambah anggota/kartu/perangkat, lalu uji melalui HTTPS.

### Jika database sudah pernah digunakan

Backup database/config terlebih dahulu, aktifkan maintenance, kemudian jalankan `php database/migrate-card-history.php --backup-confirmed` untuk menambah riwayat kartu. **Jangan jalankan installer ulang atau hapus database lama.** Data lama dipertahankan; catatan awal migrasi bukan rekonstruksi riwayat masa lalu. Baca panduan lengkap sebelum menjalankan migrasi.

Ikuti panduan lengkap sebelum membuka akses publik:

- [Menu Anggota & Kartu, penggantian dan migrasi riwayat](docs/MEMBERS_AND_CARDS.md)
- [Deployment dan checklist operasional](docs/DEPLOYMENT.md)
- [Kontrak REST API ESP32](docs/API.md)
- [Arsitektur, ERD, aturan, dan role](docs/ARCHITECTURE.md)
- [Pengujian dan batas verifikasi](docs/TESTING.md)

## Status verifikasi

Lint PHP, tes unit, siklus kartu/riwayat dengan SQLite, guard API, dan pemeriksaan sintaks JavaScript telah dijalankan; rincian hasil terbaru ada di TESTING.md. PHP diuji memakai runtime WebAssembly, bukan PHP-FPM produksi. **Pengujian integrasi MySQL/browser dan deployment belum dijalankan** karena database serta akses VPS belum tersedia. Script integrasi dan checklist tersedia; jangan menganggap instalasi produksi sudah tervalidasi.

Tidak ada commit/push otomatis atau perubahan konfigurasi/data produksi. Tidak ada akun/password default yang ditanam dalam kode.
