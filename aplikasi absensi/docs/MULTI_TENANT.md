# Multi grup dan tiga jenis akun

## Model akses

**Superadmin** adalah akun platform global, bukan role pada tabel users grup. Database platform menyimpan `platform_users` dan `platform_logs`. Superadmin login dengan jenis **Superadmin**, tanpa kode grup. Halaman `groups.php` menampilkan ringkasan seluruh grup, termasuk status DB yang tidak tersedia dan audit platform. Tombol Kelola data membuka dashboard dan seluruh halaman pengelolaan dalam konteks grup pilihan. Superadmin dapat mengakses data grup nonaktif; login lokal/API perangkat tetap ditolak ketika grup nonaktif. Tidak ada query campur lintas grup pada halaman CRUD atau CSV: pilih satu grup dulu.

**Admin** adalah pengelola grup sendiri. Dapat menambah Admin lain dan akun Anggota, mengelola data dan perangkat, reset password akun grup, laporan, CSV, pengaturan dan audit grup. Tidak dapat membuka console platform, mengganti grup lewat URL/POST, membuat atau reset akun Superadmin. Admin terakhir yang aktif tidak boleh dinonaktifkan/diturunkan; Admin tidak dapat menurunkan/nonaktifkan diri sendiri.

**Anggota** adalah akun baca-saja yang ditautkan ke `users.member_id`, unik dan FK ke `members.id` dalam database grup. Anggota hanya memiliki izin `personal.view`; dashboard pengelolaan, daftar anggota/kartu/perangkat, riwayat umum, CSV, akun, pengaturan dan audit ditolak backend (bukan sekadar menyembunyikan menu). Halaman pribadinya mengambil member_id dari identitas yang dibaca ulang dari DB setiap request; parameter ID/grup/export dari URL tidak mengubah identitas. Profil, kartu, riwayat dan jumlah/pagination semua memakai identitas itu. Tidak ada tombol mutasi/ekspor untuk Anggota. Akun tanpa tautan, nonaktif, atau anggota nonaktif tidak dapat login/melanjutkan sesi.

## Pemisahan database

- Setiap grup memiliki database dan user database berbeda, grant hanya untuk database itu.
- Platform memiliki database dan kredensial tersendiri; jangan gunakan DB grup untuk platform. Registry menolak host+port+nama DB yang sama antar grup atau dengan platform. Jangan menyiasati dengan alias host berbeda menuju DB fisik sama.
- Registry privat hanya berisi konfigurasi koneksi terpercaya, bukan input nama database dari pengguna. Tidak di-Git, tidak writable oleh PHP worker. Disarankan di luar document root.
- Kode grup bukan rahasia. Login lokal memerlukan kode + username + password; API perangkat memerlukan `X-Tenant-Id`, Device ID dan token yang cocok pada grup itu. Tidak ada API token global Superadmin untuk ESP32.
- Username/email, kode anggota, UID, Device ID dan Transaction ID dapat sama antar grup, independen. Di dalam grup constraint unik tetap berlaku.
- Konteks grup immutable dalam satu request. Perpindahan Superadmin hanya melalui POST + CSRF setelah akun global diperiksa ulang di DB platform; session ID dan CSRF dirotasi, token perangkat sekali-tampil dibersihkan. Form dari tab grup lama tidak dapat tertulis ke grup baru karena token CSRF sudah berbeda. Satu browser/session aktif hanya satu konteks grup; gunakan profil browser berbeda untuk akses bersamaan.
- Status/role/tautan/password akun dibaca ulang setiap request. Reset password mencabut sesi lama pada request berikutnya. Sesi sebelum versi tiga role tidak diterima.
- Audit Superadmin disimpan secara global dan diberi label Superadmin pada log grup. `created_by`, `registered_by`, `updated_by`, `activity_logs.user_id` memakai NULL untuk Superadmin: ID platform tidak pernah disamakan dengan ID akun lokal yang kebetulan sama.

## Instalasi baru

1. Backup konfigurasi server yang akan diubah. Siapkan DB platform kosong dan DB setiap grup kosong. Gunakan charset utf8mb4 dan InnoDB.
2. Isi `CONTROL_DB_HOST/PORT/NAME/USER/PASS` di `.env`. Kredensial platform tidak perlu akses database grup.
3. Salin `config/tenants.example.json` ke misalnya `/etc/absensi/tenants.json`, isi koneksi tiap grup. Set `TENANTS_FILE` ke path absolut itu. Permission 640, hanya terbaca deploy/PHP worker; web worker tidak boleh menulisnya.
4. `php database/install-control.php`: membuat Superadmin (minimal password 12 byte). Installer menolak database berisi tabel. Input password terlihat; gunakan terminal privat. Tidak ada password default.
5. `TENANT_ID=kantor-a php database/install.php`: membuat Admin grup A dan skema lokal baru. Ulangi B. Setelah instalasi, gunakan user runtime dengan SELECT/INSERT/UPDATE; hak DDL hanya untuk provisioning/migrasi terkontrol.
6. Login Admin → tambah anggota → Akun Grup → tambah akun role Anggota dan pilih anggota yang sesuai. Tautan satu anggota/satu akun dijaga unique constraint. Tidak ada penautan otomatis berdasarkan nama/email.
7. Login Superadmin untuk ringkasan dan pengelolaan semua grup. Penambahan DB/entri registry baru tetap dilakukan administrator VPS secara terkontrol; tidak ada pendaftaran perusahaan publik atau tombol provisioning palsu.

## Upgrade database lama (wajib maintenance + backup)

Tidak ada penghapusan, penggabungan, atau pemindahan record absensi/anggota/kartu/perangkat. Model database-per-grup tetap dipertahankan untuk menghindari migrasi seluruh data menjadi baris campuran.

1. Tutup traffic website/API sementara. Backup konsisten **setiap database grup**, `.env`, registry, dan konfigurasi web server. Simpan di luar document root, uji restore ke DB terpisah. Jangan menganggap opsi `--backup-confirmed` membuat backup otomatis: opsi itu hanya pengakuan operator bahwa backup sudah dilakukan.
2. Masukkan setiap DB lama ke registry dengan kode yang benar. Jika sebelumnya hanya satu DB dan belum punya registry, `.env` lama `DB_NAME`, `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS` dapat dipakai sebagai satu grup dengan kode `utama` (atau LEGACY_GROUP_CODE). Kompatibilitas ini **hanya** jika file registry default tidak ada dan TENANTS_FILE tidak diset; registry eksplisit hilang/JSON rusak tidak pernah fallback ke DB lain. Login lokal boleh mengosongkan kode khusus mode lama ini. API tetap wajib kode grup.
3. Jangan menimpa `.env`/registry lama dengan contoh. Tambahkan konfigurasi platform terpisah; **jangan mengubah database lama menjadi DB platform**. Jalankan installer platform hanya pada DB baru kosong.
4. Dengan kredensial migrasi yang dibatasi database sasaran, jalankan untuk masing-masing grup:

   ```sh
   TENANT_ID=kantor-a php database/migrate-roles.php --backup-confirmed
   TENANT_ID=kantor-b php database/migrate-roles.php --backup-confirmed
   ```

5. Migrasi memeriksa tabel sumber, menambah `users.member_id` nullable + unique + FK, menyediakan role `admin`/`anggota`, dan mencatat versi `roles_v3`. Owner lama menjadi Admin grup (password/status dipertahankan). Admin lama tetap Admin. Operator, Viewer, dan role lokal tak dikenal (termasuk superadmin lokal) menjadi Anggota **nonaktif** dengan tautan NULL. Data akun tidak dihapus. Tidak ada peningkatan lokal menjadi global secara otomatis. Role legacy yang tak dipakai boleh tetap ada secara historis, tetapi tidak menjadi pilihan UI/izin runtime.
6. Login Admin atau Superadmin → buka Akun Grup → periksa dan tautkan akun nonaktif ke identitas anggota yang tepat lalu aktifkan. Bila seseorang memang pengelola, Admin dapat memilih role Admin secara sadar. Jangan menebak tautan berdasarkan email/nama.
7. Session versi lama dipaksa login ulang. Admin lama tanpa kolom member_id belum boleh login sampai migrasi; console Superadmin menandai grup belum siap, bukan menjalankan CRUD pada skema lama. Firmware/integrasi tetap harus mengirim X-Tenant-Id.
8. Cocokkan jumlah anggota/kartu/perangkat/record dan sampel histori sebelum/sesudah. Jalankan pengujian akses tiga role sebelum membuka maintenance. Migrasi idempoten untuk versi yang sudah tercatat; DDL MySQL tidak atomik, jadi periksa dan perbaiki kegagalan parsial lalu ulangi. Jangan drop database/tabel untuk memperbaiki migrasi.

Jika DB sumber pernah dimodifikasi di luar skema repository, lakukan inspeksi skema di staging terlebih dahulu. Tidak ada script yang menebak distribusi data yang sebelumnya tercampur dalam satu database. Rollback aplikasi setelah migrasi harus diuji dari backup di lingkungan terpisah; jangan restore secara membabi-buta di atas transaksi baru.

## Batas keamanan dan verifikasi

Ini isolasi database, bukan isolasi proses: administrator server dan proses PHP memiliki akses sesuai kredensial registry. Lindungi VPS, registry, backup, log dan sesi. DB B mati tidak seharusnya membatalkan akses DB A; console menampilkan B tidak tersedia. Operasi platform memerlukan DB platform; akun lokal tetap dapat bekerja tanpa query DB platform.

Uji MySQL dua grup, migrasi legacy, serta browser tiga role **wajib dijalankan di staging sebelum deployment**. Sandbox hanya memverifikasi lint, kebijakan akses, routing fail-closed, dan SQL pribadi menggunakan SQLite. Lihat TESTING.md untuk hasil nyata dan keterbatasan.
