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

Dari folder `aplikasi absensi`:

```sh
find . -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/unit.php
python3 tests/api_guards.py
node --check assets/js/app.js
```

Unit/guard tidak memerlukan DB, tetapi `storage/rate_limits` harus writable. Jalankan di lingkungan uji, bukan sebagai endpoint HTTP. Rate limit guard menggunakan key IP CLI `0.0.0.0`; pengulangan >240 kali/menit dapat memicu limiter.

## Integrasi MySQL (tersedia, BELUM dijalankan di sandbox)

Siapkan DB **baru dan kosong** dengan nama misalnya `absensi_test_20261206`. User DB hanya berhak pada DB uji tersebut. Jangan gunakan DB produksi. Daftarkan koneksi DB uji di registry privat TENANTS_FILE dan pilih kode instansi melalui TENANT_ID. Nama database wajib diawali `absensi_test_`; script menolak DB yang sudah ada tabelnya dan tidak menghapus tabel/data.

```sh
php tests/integration.php
```

Script membuat skema dan fixture uji, memeriksa check-in, retry idempoten, konflik ID, satu check-in per hari, jendela duplikat, kartu asing/nonaktif, anggota nonaktif, check-out dan UID invalid. Data uji dipertahankan agar bisa diperiksa. Untuk mengulang, gunakan DB uji kosong baru. Jangan menjalankan installer sebelum integration script karena script membutuhkan DB kosong.

Sesudah integrasi lulus, lakukan checklist deployment di DEPLOYMENT.md termasuk pengiriman scan bersamaan dengan beberapa proses, retry setelah timeout, dan uji browser per role. Uji minimal satu MySQL/MariaDB target serta PHP versi produksi, bukan hanya WebAssembly.

## Tambahan pengujian multi-instansi

`python3 tests/tenancy.py` telah dijalankan menggunakan PHP WebAssembly: **9 pemeriksaan lulus**, mencakup pemetaan A/B, fail-closed tanpa tenant/kode asing/nonaktif, penolakan path injection dan switching konteks, GET tidak mengganti tenant, serta duplikasi DB di registry. Unit 19 dan guard API 12 juga dijalankan ulang dan lulus.

`tests/isolation.py` tersedia untuk dua database MySQL uji kosong; **belum dijalankan**. Uji browser IDOR, login dua instansi dan token API terhadap DB nyata juga belum dijalankan. Baca MULTI_TENANT.md sebelum deployment/migrasi.

Lint setelah perubahan multi-instansi: **30 file PHP lulus** (runtime WebAssembly). Sintaks dua script Python baru dan JavaScript juga diperiksa. Tidak ada deployment atau perubahan data produksi.
