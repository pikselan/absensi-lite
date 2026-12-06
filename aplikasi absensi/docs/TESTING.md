# Pengujian tiga role dan multi grup

## Hasil nyata di sandbox (6 Desember 2026)

PHP native/MySQL/MariaDB/web server produksi dan akses VPS tidak tersedia. Pengujian PHP memakai runtime **PHP WebAssembly 8.5.13** di `.cache` (diabaikan Git, bukan dependency produksi).

- **51 pemeriksaan unit lulus**: UID, escaping, status perangkat, token/hash/UUID, CSRF/CSV, matriks tiga role, penolakan role legacy, Superadmin lokal palsu, FK aktor platform NULL, anggota tanpa tautan/nonaktif, skema lama belum dimigrasi, rate limit.
- **10 pemeriksaan SQL data pribadi lulus menggunakan SQLite in-memory**: profil/kartu/riwayat/total/pagination hanya identitas session, GET/POST member_id lain tidak mengubah identitas, ID sama di dua DB independen, identitas non-Anggota ditolak. Ini menjalankan query repository pribadi yang sama, **bukan** membuktikan seluruh SQL MySQL/halaman HTTP.
- **14 pemeriksaan routing grup lulus**: pemetaan A/B, tanpa kode/asing/nonaktif/path injection ditolak, switching dalam request ditolak, GET tidak memilih grup, DB duplikat/DB platform sama ditolak, registry eksplisit hilang tidak fallback, kompatibilitas DB lama `utama`, kode salah tidak fallback, konteks Superadmin dapat membuka grup nonaktif.
- **12 guard API lulus**: health/heartbeat/scan masing-masing 405 metode, 426 HTTPS, 415 content type, 401 tanpa kredensial; HTTP code dan payload diperiksa.
- Lint **37 file PHP** lulus; sintaks JavaScript dan script Python diperiksa.

**Belum dijalankan:** instalasi dan migrasi pada MySQL/MariaDB nyata, grant user database, login browser/platform, query ringkasan lintas grup, manajemen akun/password di browser, sesi/CSRF saat pindah tab/grup, concurrent scan, end-to-end device auth dengan DB, konfigurasi Apache/Nginx/TLS, dan deployment produksi. Tidak ada klaim semua alur end-to-end sudah teruji.

## Menjalankan tes lokal

Dari `aplikasi absensi` pada mesin ber-PHP native:

```sh
find . -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/unit.php
php tests/personal.php                # memerlukan pdo_sqlite untuk tes in-memory
python3 tests/tenancy.py
python3 tests/api_guards.py
node --check assets/js/app.js
```

Tes unit/routing/guard tidak memerlukan MySQL; storage limiter harus writable. Jangan jalankan tes di produksi atau endpoint HTTP. Tes routing kompatibilitas lama mengasumsikan config/tenants.json produksi tidak ada; gunakan checkout uji bersih. Guard memakai IP CLI 0.0.0.0, pengulangan berlebihan dapat terkena limiter.

## Integrasi MySQL/MariaDB — tersedia, belum dijalankan

Buat database uji **baru dan kosong** bernama `absensi_test_*`, user terbatas, registry privat berisi koneksi uji. Set TENANTS_FILE dan TENANT_ID. Tidak perlu installer sebelumnya: script integrasi menolak DB berisi tabel, membuat skema/fixture sendiri, dan **mempertahankan data** untuk inspeksi.

```sh
TENANT_ID=tenant-test-a php tests/integration.php
```

Cakupan: check-in/out, retry idempoten, konflik ID/payload, scan duplikat, kartu/anggota nonaktif, UID invalid, migrasi Owner menjadi Admin, penonaktifan role legacy tanpa tautan, record absensi tidak berubah, migrasi ulang idempoten, tautan profil dan unique member_id. Uji DDL dari skema tanpa kolom member_id serta restore backup harus dilakukan tambahan pada salinan database versi sebelumnya, bukan database produksi.

Untuk dua database kosong berbeda dan registry dua grup uji:

```sh
python3 tests/isolation.py tenant-test-a tenant-test-b
```

Script menjalankan integrasi di kedua DB, membuktikan fixture A tidak terbaca di B, ID transaksi sama independen dan token A tidak lolos verifikasi hash perangkat di database B. Ini bukan pengganti uji HTTP token end-to-end. Gunakan database uji baru setiap pengulangan; tidak ada drop otomatis.

## Checklist regresi wajib di staging

Ikuti DEPLOYMENT.md/MULTI_TENANT.md. Minimal:

1. Snapshot hitungan/sampel semua data lama; migrasi maintenance setelah backup teruji; bandingkan sesudah dan rerun idempoten. Simulasikan DDL parsial dan recovery pada salinan uji.
2. Platform DB baru: Superadmin login tanpa grup, daftar A/B/nonaktif, pilih grup, semua modul CRUD/CSV/audit; ID akun global=ID lokal tidak menyebabkan collision FK.
3. Admin A/B: grup/ID sama di dua profil browser, manipulasi URL/POST kode grup, reset password akun, penggantian role/member: hanya DB sendiri. Akses groups.php dan role superadmin ditolak. Admin terakhir dilindungi.
4. Anggota A1/A2/B1: anggota tidak aktif/akun tidak tertaut ditolak, data pribadi saja, semua halaman manajemen dan CSV langsung ditolak, member_id/id/tenant_id request diabaikan pada query pribadi, POST pribadi 405.
5. Reset password mencabut session, nonaktif/ubah role/tautan dibaca ulang; sesi lama login ulang; form tab lama gagal CSRF setelah Superadmin ganti grup.
6. Auth API setiap endpoint/kode grup, token/reset/nonaktif, duplicate/concurrent scans, waktu server, heartbeat/offline, jendela jam/terlambat, laporan dan CSV formula escaping.
7. File internal tidak dapat diunduh, error DB tidak membocorkan detail, DB grup offline tidak membocorkan/fallback ke DB lain. Uji minimal PHP/MySQL/MariaDB versi target.

Tidak ada deployment atau migrasi data produksi yang dilakukan dari sandbox ini.
