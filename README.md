# Absensi Lite — Sistem Absensi RFID

Website **multi-instansi dengan database terpisah per instansi** dan backend REST API PHP Native + MySQL/MariaDB untuk perangkat pembaca RFID ESP32.

## Folder proyek

- **[`aplikasi absensi/`](aplikasi%20absensi/)** — website, API, skema database, installer CLI, pengujian, dan dokumentasi.
- **[`firmware esp32/`](firmware%20esp32/)** — disiapkan untuk tahap terpisah; firmware belum dikerjakan.

## Fitur yang diimplementasikan

- Login Owner/Admin/Operator/Viewer, RBAC, session, CSRF, password hashing.
- Dashboard dengan pembaruan Fetch, ringkasan kehadiran, monitoring online/offline.
- Manajemen anggota, beberapa kartu unik per anggota, aktivasi/nonaktif sesuai role.
- Registrasi perangkat dengan token acak yang di-hash dan ditampilkan sekali, reset token.
- API health/heartbeat/scan berautentikasi, JSON/HTTPS, rate limit.
- Mesin absensi dengan transaksi DB, retry idempoten, validasi kartu/anggota/jam, duplikat dan keterlambatan.
- Riwayat dengan filter, rekap berhalaman, ekspor CSV, pengaturan, pengguna, audit log.

## Mulai menggunakan

Memerlukan PHP 8.2+, PDO MySQL, MySQL 8/MariaDB 10.6+, serta Apache/Nginx dengan HTTPS.

1. Buat database **kosong** dan user DB terbatas **untuk setiap instansi**.
2. Masuk `cd 'aplikasi absensi'`, salin `.env.example` menjadi `.env`, atur `TENANTS_FILE` ke registry privat berdasarkan `config/tenants.example.json`.
3. Jalankan `TENANT_ID=kantor-a php database/install.php` untuk skema dan Owner pertama. Installer tidak menghapus atau menimpa database yang sudah berisi tabel.
4. Konfigurasikan document root ke folder aplikasi, bukan root repository. Aktifkan aturan proteksi internal dan routing API.
5. Login dengan **kode instansi**, username dan password. Tentukan zona waktu/jam sebelum transaksi pertama, tambah anggota/kartu/perangkat, lalu uji melalui HTTPS.

Ikuti panduan lengkap sebelum membuka akses publik:

- [Isolasi multi-instansi, onboarding dan transisi data lama](aplikasi%20absensi/docs/MULTI_TENANT.md)
- [Deployment dan checklist operasional](aplikasi%20absensi/docs/DEPLOYMENT.md)
- [Kontrak REST API ESP32](aplikasi%20absensi/docs/API.md)
- [Arsitektur, ERD, aturan, dan role](aplikasi%20absensi/docs/ARCHITECTURE.md)
- [Pengujian dan batas verifikasi](aplikasi%20absensi/docs/TESTING.md)

## Status verifikasi

Lint 29 file PHP, 19 pemeriksaan unit, 12 pemeriksaan guard API, dan pemeriksaan sintaks JavaScript lulus di sandbox. PHP diuji memakai runtime WebAssembly, bukan PHP-FPM produksi. **Pengujian integrasi MySQL/browser dan deployment belum dijalankan** karena database serta akses VPS belum tersedia. Script integrasi dan checklist tersedia; jangan menganggap instalasi produksi sudah tervalidasi.

Tidak ada commit/push otomatis atau perubahan konfigurasi/data produksi. Tidak ada akun/password default yang ditanam dalam kode.

Tambahan verifikasi multi-instansi: 9 tes routing fail-closed lulus; integrasi dua database belum dijalankan. Owner hanya mengelola instansinya sendiri. Semua API perangkat kini mewajibkan header `X-Tenant-Id`.
