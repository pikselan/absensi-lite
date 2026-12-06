# Pengujian dan batas verifikasi

## Hasil di sandbox — 6 Desember 2026

PHP native, MySQL/MariaDB, Apache/Nginx, dan akses VPS tidak tersedia. Runtime PHP WebAssembly 8.5.13 dari `@php-wasm/cli` dipasang hanya di `.cache` (diabaikan Git), bukan dependency produksi.

Pengujian yang benar-benar dijalankan:

- Lint 29 file PHP: tidak ada syntax error.
- `tests/unit.php`: 19 pemeriksaan lulus (UID, escaping, status online/offline, token hash/acak, UUID, CSRF, CSV escaping, RBAC, rate limit).
- Guard 3 endpoint: masing-masing 405 method, 426 HTTPS, 415 content type, 401 tanpa kredensial; total 12 pemeriksaan lulus, termasuk verifikasi HTTP status.
- `node --check assets/js/app.js`: lulus.

**Belum diuji:** eksekusi skema pada MySQL/MariaDB, instalasi Owner, login/CRUD via browser, autentikasi token valid terhadap DB, transaksi scan/locking/concurrency, SQL laporan, ekspor browser, konfigurasi Apache/Nginx, dan deployment TLS produksi. Lint/unit tidak membuktikan hal-hal ini berfungsi end-to-end. Tidak ada klaim deployment selesai.

## Menjalankan ulang pada mesin PHP native

Dari root aplikasi/repository (lokasi `index.php`):

```sh
find . -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/unit.php
python3 tests/api_guards.py
node --check assets/js/app.js
```

Unit/guard tidak memerlukan DB, tetapi `storage/rate_limits` harus writable. Jalankan di lingkungan uji, bukan sebagai endpoint HTTP. Rate limit guard menggunakan key IP CLI `0.0.0.0`; pengulangan >240 kali/menit dapat memicu limiter.

## Integrasi MySQL (tersedia, BELUM dijalankan di sandbox)

Siapkan DB **baru dan kosong** dengan nama misalnya `absensi_test_20261206`. User DB hanya berhak pada DB uji tersebut. Jangan gunakan DB produksi. Isi environment DB_HOST, DB_PORT, DB_USER, DB_PASS, DB_NAME melalui environment shell/file konfigurasi terlindungi. DB_NAME wajib diawali `absensi_test_`; script menolak DB yang sudah ada tabelnya dan tidak menghapus tabel/data.

```sh
php tests/integration.php
```

Script membuat skema dan fixture uji, memeriksa check-in, retry idempoten, konflik ID, satu check-in per hari, jendela duplikat, kartu asing/nonaktif, anggota nonaktif, check-out dan UID invalid. Data uji dipertahankan agar bisa diperiksa. Untuk mengulang, gunakan DB uji kosong baru. Jangan menjalankan installer sebelum integration script karena script membutuhkan DB kosong.

Sesudah integrasi lulus, lakukan checklist deployment di DEPLOYMENT.md termasuk pengiriman scan bersamaan dengan beberapa proses, retry setelah timeout, dan uji browser per role. Uji minimal satu MySQL/MariaDB target serta PHP versi produksi, bukan hanya WebAssembly.

## Verifikasi setelah pemindahan aplikasi ke root repository

- Seluruh 39 file aplikasi dipindahkan lengkap; hash kode aplikasi tetap sama. Perubahan isi hanya pada dokumentasi dan aturan akses folder firmware.
- 69 path include/require PHP berbasis `__DIR__` berhasil diverifikasi pada lokasi baru.
- Lint 29 file PHP, 19 pemeriksaan unit, 12 guard API, dan sintaks JavaScript dijalankan ulang dari root dan lulus menggunakan runtime PHP WebAssembly.
- Aturan Apache serta contoh Nginx kini menolak akses ke `firmware_esp32/`. Penerapan aturan pada web server nyata dan integrasi MySQL masih belum diuji di sandbox.

## Menu gabungan dan riwayat kartu

Pengujian terbaru memakai PHP WebAssembly, bukan PHP-FPM/MySQL produksi:

- `tests/unit.php`: **24 pemeriksaan lulus**, termasuk batas izin penggantian kartu Owner/Admin vs Operator/Viewer dan kode perangkat baru tanpa merek hardware.
- `tests/member_cards.php`: **59 pemeriksaan lulus** pada SQLite in-memory. Menjalankan service/SQL nyata: pendaftaran atomik anggota+kartu, nomor unik, validasi pemilik/alasan, penggantian termasuk kartu terblokir, pelestarian kartu/pemilik/absensi lama, penolakan reaktivasi kartu terganti, rollback saat audit/tabel riwayat gagal, snapshot migrasi idempoten, serta render panel riwayat/form sesuai role dan escaping nama/alasan.
- Lint **34 file PHP**, 12 guard API dan sintaks JavaScript lulus.

Jalankan `php tests/member_cards.php` (butuh pdo_sqlite untuk tes). Service menggunakan lock FOR UPDATE hanya pada MySQL; tes SQLite tidak membuktikan lock/concurrency MySQL berfungsi. `tests/integration.php` sudah ditambah alur scan kartu lama vs pengganti dan baseline idempoten, tetapi **belum dijalankan** karena MySQL/MariaDB tidak tersedia.

Sebelum deploy: uji migrasi di salinan DB lama setelah backup, bandingkan record, lalu uji seluruh formulir di browser per role termasuk POST lama cards.php ditolak, pencarian nomor kartu, pagination riwayat, alasan/XSS/CSRF, dua penggantian bersamaan dan scan bersamaan dengan penggantian. Tidak ada klaim migrasi/tes browser/konfigurasi web server produksi selesai.
