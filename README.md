# Absensi Lite — Absensi RFID Multi Grup

PHP Native, PDO MySQL/MariaDB, Tailwind CDN, Vanilla JavaScript dan Fetch. Fokus website/backend API; firmware ESP32 belum dikerjakan.

## Tiga jenis akun

| Akun | Akses |
|---|---|
| **Superadmin** | Login platform tanpa kode grup. Ringkasan seluruh grup, audit lintas grup, dan akses pengelolaan seluruh data dengan memilih grup. |
| **Admin** | Login dengan kode grup. Kelola anggota, kartu, perangkat, akun Admin/Anggota, laporan, pengaturan dan audit **grup sendiri**. |
| **Anggota** | Login dengan kode grup. **Hanya baca data pribadi**: identitas, kartu dan riwayat absensinya. Tidak dapat mengakses daftar orang lain, CSV grup, pengaturan atau pengelolaan akun. |

Akun platform ada di database terpisah. Data tiap grup tetap terpisah secara fisik di database masing-masing; tidak ada penggabungan/penghapusan data lama. Satu akun Anggota wajib ditautkan ke satu data anggota dalam grupnya.

## Struktur

- `aplikasi absensi/`: website, API health/heartbeat/scan, mesin absensi, installer, migrasi, tes dan dokumentasi.
- `firmware esp32/`: disiapkan untuk tahap selanjutnya, tanpa kode firmware.

## Instalasi baru

Memerlukan PHP 8.2+ dan PDO MySQL, MySQL 8/MariaDB 10.6+, Apache/Nginx + TLS.

1. Siapkan **database platform kosong** dan database **kosong untuk tiap grup**, dengan user/kredensial berbeda dan grant terbatas.
2. Di `aplikasi absensi`, salin `.env.example` ke `.env`; isi `CONTROL_DB_*`. Salin `config/tenants.example.json` ke lokasi privat, isi koneksi setiap grup, dan set `TENANTS_FILE` ke path itu.
3. `php database/install-control.php` membuat akun **Superadmin**, tanpa password default.
4. `TENANT_ID=kantor-a php database/install.php` membuat tabel dan **Admin grup** A. Ulangi untuk B.
5. Atur document root ke folder aplikasi, bukan root repo. Terapkan proteksi internal, routing API dan HTTPS sesuai panduan.
6. Login Superadmin untuk seluruh grup atau Admin/Anggota dengan kode grup. Admin menambah data anggota lalu akun Anggota yang ditautkan secara eksplisit.

## Upgrade dari versi sebelumnya (penting)

**Jangan menjalankan installer pada database yang sudah berisi data.** Aktifkan maintenance, backup database/config dan uji restore dahulu.

```sh
# Ulangi untuk setiap database grup yang sudah ada
TENANT_ID=kantor-a php database/migrate-roles.php --backup-confirmed
```

Owner lama menjadi Admin grup. Operator/Viewer/role lokal lain menjadi akun Anggota **nonaktif**, tanpa tebakan identitas; Admin harus menautkannya lalu mengaktifkan. Tidak ada akun lokal yang otomatis menjadi Superadmin. Buat Superadmin memakai database platform baru. Sesi lama wajib login ulang.

`.env` single-group lama (`DB_NAME`, `DB_USER`, dll.) masih dapat dipakai sebagai satu grup `utama` bila registry belum ada dan TENANTS_FILE tidak diset. Untuk multi-grup gunakan registry privat. Lihat panduan transisi sebelum menjalankan perintah.

## Dokumen

- [Multi grup, role dan migrasi data lama](aplikasi%20absensi/docs/MULTI_TENANT.md)
- [Deployment dan operasional](aplikasi%20absensi/docs/DEPLOYMENT.md)
- [Arsitektur dan ERD](aplikasi%20absensi/docs/ARCHITECTURE.md)
- [Kontrak REST API ESP32](aplikasi%20absensi/docs/API.md)
- [Pengujian dan keterbatasan verifikasi](aplikasi%20absensi/docs/TESTING.md)

## Status

Kode tersedia beserta pengujian otomatis. Hasil tes yang benar-benar dijalankan tercatat di TESTING.md. Pengujian MySQL/MariaDB, migrasi pada data nyata, browser produksi dan deployment masih harus diverifikasi di lingkungan target; sandbox tidak memiliki server database atau akses VPS. Tidak ada perubahan data/config produksi.
