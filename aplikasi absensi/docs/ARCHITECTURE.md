# Arsitektur

PHP Native server-rendered + PDO prepared statements asli + Tailwind CDN + Vanilla JavaScript/Fetch. Tidak ada framework besar, SPA, layanan background wajib atau dependency npm/Composer produksi.

## Modul

- `config/config.php`: environment privat, session strict/HttpOnly/SameSite/Secure pada HTTPS, error handler umum.
- `config/tenancy.php`: registry grup, validasi koneksi, kompatibilitas single-group lama, konteks immutable per request.
- `config/database.php`: `get_db()` database grup terpilih, `get_control_db()` database platform, `inspect_group_db()` ringkasan Superadmin tanpa mengubah konteks CRUD.
- `includes/auth.php`: tiga role, pembacaan ulang identitas/tautan/password/status, guard halaman, audit lokal/global, ID aktor lokal nullable.
- `login.php`/`logout.php`: login grup atau platform, rate limit IP, password hashing/verifikasi, regenerasi session dan logout POST+CSRF.
- `groups.php`: ringkasan semua grup, pemilihan grup Superadmin lewat POST+CSRF, audit platform.
- `personal.php` + `src/PersonalData.php`: halaman baca-saja untuk identitas/kartu/riwayat milik Anggota terautentikasi saja.
- `users.php`: kelola akun Admin/Anggota grup, tautan anggota unik, reset password, perlindungan Admin terakhir.
- Halaman lokal lain: dashboard, anggota, kartu RFID, perangkat, riwayat, laporan/CSV, pengaturan dan audit lokal. Seluruhnya memerlukan izin pengelola di backend.
- `api/bootstrap.php`/`device_auth.php`: metode, HTTPS, JSON, ukuran body, limiter IP/perangkat bernamespace grup, autentikasi perangkat aktif.
- `src/AttendanceEngine.php`: transaksi scan dan validasi aturan.
- `database/`: schema grup/platform, installer database kosong dan migrasi role legacy additive.
- `tests/`, `docs/`, `storage/rate_limits/`: pengujian, panduan, data limiter privat.

## Matriks akses

| Kemampuan | Superadmin | Admin | Anggota |
|---|---|---|---|
| Ringkasan semua grup, audit platform, pilih grup | Ya | Tidak | Tidak |
| Dashboard, anggota, kartu, perangkat, riwayat umum, laporan | Semua grup lewat konteks terpilih | Grup sendiri | Tidak |
| CRUD/nonaktif/reset token, pengaturan, CSV, audit grup | Semua grup lewat konteks terpilih | Grup sendiri | Tidak |
| Kelola akun Admin/Anggota dan reset password grup | Semua grup lewat konteks terpilih | Grup sendiri | Tidak |
| Profil/kartu/riwayat pribadi baca-saja | Melalui pengelolaan data | Melalui pengelolaan data | Hanya identitas tertaut miliknya |
| Membuat Superadmin | Installer CLI platform terkontrol | Tidak | Tidak |

Tidak ada role Owner/Operator/Viewer pada runtime baru. Role lama diproses oleh migrasi, bukan dipetakan diam-diam saat otorisasi. Role superadmin di tabel lokal tidak dipercaya. Superadmin sah selalu dibaca dari platform_users dalam DB platform.

## ERD

Setiap grup memiliki skema berikut secara independen:

```mermaid
erDiagram
    roles ||--o{ users : role_id
    members o|--o| users : member_id_unique
    users o|--o{ members : created_by
    users o|--o{ rfid_cards : registered_by
    users o|--o{ devices : created_by
    users o|--o{ attendance_settings : updated_by
    users o|--o{ activity_logs : user_id
    members ||--o{ rfid_cards : member_id
    members o|--o{ attendance_records : member_id
    rfid_cards o|--o{ attendance_records : card_id
    devices ||--o{ attendance_records : device_id
```

Platform terpisah: `platform_users ||--o{ platform_logs`. Log platform menyimpan kode grup sebagai label, bukan FK lintas database. Superadmin tidak diinsert ke tabel users grup; semua FK aktor lokal memakai NULL dengan identitas tercatat di log platform/deskripsi lokal.

Semua tabel InnoDB/utf8mb4. Unique: username/email user, member_id akun, kode anggota, UID, Device ID, Transaction ID dalam satu grup. FK menjaga integritas. UI tidak menghapus anggota/riwayat, hanya penonaktifan. Index anggota+waktu, perangkat+waktu, server_time/status/UID mendukung filter. Waktu DB dan PHP diselaraskan ke pengaturan grup.

## Mesin absensi (tidak berubah kontraknya)

1. Wajib X-Tenant-Id + Device ID/token pada semua endpoint; perangkat/grup harus aktif.
2. Last seen diperbarui; heartbeat 60 detik, offline jika >180 detik tanpa komunikasi valid.
3. Scan memakai transaksi DB dengan lock singleton settings dan perangkat; cek ulang kredensial untuk race reset/nonaktif.
4. Transaction ID sama+perangkat+UID sama: replay hasil/waktu asli tanpa insert baru. Payload/perangkat berbeda: konflik 409 tanpa bocor data anggota.
5. UID dinormalisasi, kartu dan anggota divalidasi; scan sukses anggota dalam jendela duplikat ditolak, termasuk kartu lain miliknya.
6. Tipe dari jendela jam; di luar jam ditolak kecuali opsi allow_outside_window. Tetap hanya satu sukses per tipe per tanggal. Check-out tidak mensyaratkan check-in pada versi ini.
7. Waktu server NOW(), bukan jam perangkat; terlambat menurut aturan. Penolakan bisnis disimpan, malformed/tidak terautentikasi ditolak sebelum engine. Token tidak disimpan di payload.

Tidak mendukung shift lintas tengah malam, libur/ketidakhadiran, sinkronisasi offline firmware, atau public company signup. Jendela tidak tumpang-tindih. Zona waktu tak boleh diganti setelah ada record tanpa migrasi waktu terencana. Laporan menghitung data sukses yang benar-benar ada, bukan asumsi hari kerja.

## Keamanan/efisiensi

Prepared statements asli, output escape, validasi backend/CSRF semua mutasi website, penolakan IDOR melalui pemisahan DB dan identitas pribadi dari sesi. Password reset memutus sesi pada request berikutnya. Regenerasi ID/CSRF saat perpindahan grup Superadmin melindungi form tab lama. Limiter file menggunakan hash nama file dan flock, fail-closed jika storage gagal. CSV formula di-escape; query tanggal memakai range dan rekap dipaginasi. Dashboard refresh Fetch saat tab aktif. Scan diserialkan oleh lock pendek untuk skala VPS kecil; ukur beban sebelum memperbesar skala. Ringkasan platform membuat satu koneksi per grup berurutan; kegagalan satu grup ditampilkan terpisah.
