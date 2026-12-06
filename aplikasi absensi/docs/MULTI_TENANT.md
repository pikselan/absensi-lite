# Isolasi multi-instansi (database per instansi)

Satu website/PHP deployment melayani banyak kantor, dengan **database dan user database berbeda untuk setiap instansi**. Seluruh tabel, termasuk roles, users, members, kartu, perangkat, records, settings dan audit berada di database masing-masing. Tidak ada query dashboard/laporan lintas instansi dan tidak ada akses Super Admin lewat website. Owner adalah Owner instansi, bukan pemilik seluruh platform.

## Alur

- Login meminta **kode instansi + username + password**. Kode memilih konfigurasi terpercaya, kemudian password diverifikasi di database instansi itu. Kode instansi bukan rahasia/autentikasi.
- Session menyimpan kode instansi hanya setelah login berhasil; identitas user diikat ke kode tersebut. Session versi lama harus login ulang. Parameter GET/POST/header pada halaman CRUD tidak dapat mengganti konteks session.
- Konteks koneksi immutable sepanjang request. Tidak ada fallback ke database global jika kode hilang/tidak valid/nonaktif atau registry gagal dibaca.
- ESP32 wajib menyertakan **`X-Tenant-Id: kantor-a`** di setiap endpoint. Token diverifikasi hanya terhadap perangkat di database instansi tersebut. Token A tidak memberikan akses ke B meskipun ID numerik/Device ID sama. Limiter perangkat diberi namespace instansi; limiter IP tetap global untuk perlindungan brute-force.
- Username/email, kode anggota, UID dan Transaction ID boleh sama di instansi berbeda; tetap unik dalam satu instansi sesuai constraint yang ada. Pengaturan jam/zona waktu dan Owner aktif terakhir independen.

## Menambah instansi (administrator server, bukan pengguna website)

1. Buat database kosong `absensi_kantor_a` ber-charset utf8mb4 dan akun DB **khusus** `absensi_kantor_a` dengan grant hanya pada database itu. Jangan memberi user A hak akses DB B. Jangan gunakan akun root atau satu user all-databases untuk runtime.
2. Salin `config/tenants.example.json` ke lokasi privat misalnya `/etc/absensi/tenants.json`. Isi kode, nama, host, port, nama database, user/password. Contoh tidak mengandung kredensial aktual.
3. Set `TENANTS_FILE="/etc/absensi/tenants.json"` di `.env`. File harus terbaca PHP-FPM dan CLI deploy, tetapi tidak dapat ditulis web worker; permission 640, parent directory terbatas. Registry asli tidak boleh di-Git/backup publik. Default path `config/tenants.json` juga diblokir web server, tetapi path di luar document root lebih disarankan.
4. Registry menolak dua kode yang menunjuk host+port+nama database sama. Administrator tetap bertanggung jawab tidak memakai alias DNS berbeda yang menunjuk database fisik sama.
5. Gunakan kredensial provisioning yang hanya berhak database baru saat instalasi; jalankan dari folder aplikasi:

   ```sh
   TENANT_ID=kantor-a php database/install.php
   ```

   Installer menampilkan instansi sasaran, menolak DB berisi, meminta Owner dan memasang schema yang sama. Setelah instalasi, ganti kredensial registry ke akun runtime SELECT/INSERT/UPDATE terbatas database itu. Jangan meninggalkan hak DDL pada web worker.
6. Ulangi untuk `kantor-b` dengan DB/user/password berbeda. Login kantor A dengan kode `kantor-a`; login kantor B dengan kode `kantor-b`. Atur zona waktu sebelum transaksi pertama.
7. Daftarkan perangkat dari session kantor yang benar, salin token sekali, dan kirim kode instansi bersamanya. Setelah firmware dibuat nanti, kode instansi menjadi bagian konfigurasi perangkat.

Tidak ada pendaftaran perusahaan publik, pemindahan data antar instansi, pemilihan DB oleh input klien, atau switching tenant tanpa login ulang. Satu session browser aktif untuk satu instansi; gunakan profil browser terpisah bila perlu login A dan B bersamaan.

## Instalasi lama (tanpa kehilangan data)

**Tidak perlu menambah tenant_id pada tabel lama** karena batas isolasi adalah database, bukan filter baris.

1. Aktifkan maintenance/tutup akses sementara. Backup konsisten database lama, `.env`, dan konfigurasi server; simpan di luar document root dan uji restore terpisah.
2. Masukkan database lama sebagai **satu** entri registry (misalnya `kantor-a`) dengan user DB terbatas hanya database itu. Semua user/kartu/perangkat/record lama otomatis tetap milik instansi A; tidak ada pemindahan atau penghapusan data.
3. Jangan jalankan installer pada database lama. `.env` DB_HOST/DB_NAME/DB_USER/DB_PASS lama tidak lagi dipakai runtime; routing hanya registry. Simpan backup konfigurasi privat lalu hapus kredensial usang dari konfigurasi aktif bila sudah terverifikasi.
4. Buat database kosong dan Owner terpisah untuk B. Tidak ada penyalinan data A ke B.
5. Semua user lama login ulang dengan kode instansi A. Tambahkan X-Tenant-Id pada integrasi API lama; tanpa header sekarang HTTP 401. Ini perubahan kontrak yang disengaja, bukan fallback tenant default yang bisa salah tujuan.
6. Uji A/B sebelum membuka maintenance. Untuk rollback aplikasi, pulihkan kode/config lama; database lama tidak diubah oleh penambahan fitur ini. Jangan drop database lain.

## Penonaktifan dan batas operasional

Set `active:false` untuk menghentikan login, akses session berikutnya, dan API instansi. Request yang sudah berjalan dapat selesai. Setiap request membaca registry kembali. Jangan menghapus data untuk menonaktifkan instansi.

DB terpisah memberikan isolasi kuat terhadap kelalaian filter SQL/IDOR antar instansi, tetapi bukan isolasi proses/host: administrator VPS dan proses PHP yang membaca registry memiliki akses sesuai kredensialnya. Lindungi server dan backup; organisasi dengan persyaratan lebih ketat dapat membutuhkan deployment terpisah. Registry lokal cocok untuk jumlah instansi terbatas; onboarding dilakukan operator server secara terkontrol.

## Verifikasi wajib

- Jalankan `python3 tests/tenancy.py`: uji routing A/B, tanpa tenant, kode asing/nonaktif, path injection, pergantian konteks, input GET, dan konfigurasi DB duplikat.
- `tests/unit.php` dan guard API tetap dijalankan.
- Di lingkungan MySQL, siapkan dua database **kosong** `absensi_test_*`, registry dua tenant uji, lalu `python3 tests/isolation.py tenant-test-a tenant-test-b`. Script menggunakan PHP native; mengisi fixture, menguji data A tak terlihat di B, Transaction ID independen, dan hash token A ditolak oleh database B.
- Uji browser A/B dalam profil terpisah: gunakan ID numerik sama, ubah URL edit/member/filter/device/CSV/password reset; data/aksi hanya mengenai database session masing-masing. Verifikasi settings, audit, CSV, serta token API salah-instansi. Uji koneksi B mati tidak memengaruhi query DB A.

Uji routing tanpa DB sudah dijalankan di sandbox. Integrasi dua database dan browser **belum dijalankan** karena MySQL/VPS tidak tersedia; script tersedia, bukan klaim hasil lulus.
