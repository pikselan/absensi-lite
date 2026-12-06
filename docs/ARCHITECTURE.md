# Arsitektur dan aturan sistem

PHP Native server-rendered, PDO MySQL prepared statements asli, Tailwind CDN, Vanilla JavaScript. Form menggunakan POST + CSRF + redirect + flash. Dashboard diperbarui lewat Fetch setiap 30 detik saat tab aktif, tanpa SPA. Tidak ada dependensi npm/Composer untuk produksi.

## Struktur

Seluruh file aplikasi berada langsung di root repository (lokasi `index.php`). Folder `firmware_esp32/` terpisah untuk tahap firmware dan diblokir dari akses HTTP.

- `config/`: environment, session/error handler, PDO.
- `includes/`: RBAC, layout, validasi, CSRF, helper, rate limiter.
- Halaman root: login/logout, dashboard, Anggota & Kartu (gabungan), Perangkat Absensi, riwayat, laporan, pengaturan, pengguna, audit. `cards.php` hanya mengarahkan tautan lama; mutasi POST lama ditolak.
- `api/bootstrap.php` dan `device_auth.php`: JSON/HTTPS/method/size/rate limit/auth.
- `api/v1/`: health, heartbeat, scan.
- `src/AttendanceEngine.php`: validasi dan transaksi scan.
- `src/MemberCards.php`: pendaftaran anggota+kartu, tambahan/penggantian/status kartu dalam transaksi bersama riwayat dan audit.
- `src/CardHistoryMigration.php`/`database/migrate-card-history.php`: snapshot data lama yang idempoten, tanpa mengubah kartu/absensi.
- `database/`: skema non-destruktif dan installer CLI database kosong.
- `storage/rate_limits/`: data limiter privat (tidak di-Git).
- `tests/`: unit, guard HTTP, integrasi MySQL khusus database uji.
- `docs/`: API, deployment, arsitektur, hasil pengujian.

## ERD

```mermaid
erDiagram
    roles ||--o{ users : role_id
    users o|--o{ members : created_by
    users o|--o{ devices : created_by
    users o|--o{ rfid_cards : registered_by
    users o|--o{ activity_logs : user_id
    users o|--o{ attendance_settings : updated_by
    members ||--o{ rfid_cards : member_id
    members o|--o{ attendance_records : member_id
    rfid_cards o|--o{ attendance_records : card_id
    devices ||--o{ attendance_records : device_id
    members ||--o{ card_history : member_id
    rfid_cards o|--o{ card_history : old_card_id
    rfid_cards o|--o{ card_history : new_card_id
    users o|--o{ card_history : user_id
```

Semua tabel InnoDB/utf8mb4. Unique: role, username, email user, kode anggota, UID, Device ID, Transaction ID. FK menjaga relasi; UI tidak menyediakan penghapusan data, hanya penonaktifan. Index waktu, anggota+waktu, perangkat+waktu, status dan UID mendukung pencarian/laporan. UID/Transaction ID tidak boleh berisi data pribadi.

## Matriks akses

| Kemampuan | Owner | Admin | Operator | Viewer |
|---|---|---|---|---|
| Lihat dashboard, anggota, kartu, perangkat, riwayat, laporan | Ya | Ya | Ya | Ya |
| Tambah/edit anggota dan kartu | Ya | Ya | Ya | Tidak |
| Aktif/nonaktif anggota/kartu | Ya | Ya | Tidak | Tidak |
| Daftar/edit/nonaktif/reset token perangkat | Ya | Ya | Tidak | Tidak |
| Ekspor CSV | Ya | Ya | Ya | Tidak |
| Pengaturan dan audit log | Ya | Ya | Tidak | Tidak |
| Pengguna/role/password | Ya | Tidak | Tidak | Tidak |

Role/status pengguna dibaca ulang setiap request. Akun sendiri tidak dapat dinonaktifkan atau diturunkan role-nya; Owner aktif terakhir dilindungi lock. Sesi idle default 8 jam, cookie HttpOnly/SameSite Lax/Secure pada HTTPS, ID sesi diganti setelah login. Password user minimal 8 karakter (Owner installer 12), maksimum 72 byte untuk menghindari pemotongan bcrypt.

## Mesin absensi

1. Auth perangkat aktif, limiter IP/perangkat, sentuh last seen.
2. Mulai transaksi, lock singleton settings dan perangkat; validasi kredensial ulang untuk race reset/nonaktif.
3. Cari ID transaksi: payload/perangkat sama mengembalikan status/record/waktu lama; berbeda konflik tanpa data anggota.
4. Validasi UID, kartu dan anggota (baris dikunci).
5. Cegah scan sukses anggota yang sama dalam jendela duplikat, termasuk lintas kartu.
6. Pilih tipe dari jendela check-in/out. Jika di luar dan opsi izinkan aktif, tipe berdasarkan transaksi terakhir hari itu. Tidak mendukung shift lintas tengah malam.
7. Hanya satu sukses per tipe per anggota per tanggal kalender. Mode di luar jam tidak mengizinkan check-in/out berulang. Check-out tanpa check-in dapat dicatat dalam jendela check-out (tidak ada aturan wajib pasangan pada versi ini).
8. Check-in setelah ambang late dianggap terlambat. Insert dengan NOW database, commit; kegagalan insert selalu error, bukan sukses palsu.

Lock settings menyerialkan scan lintas perangkat, tepat untuk skala kecil dan memastikan transaksi atomik tanpa layanan tambahan. Penolakan bisnis disimpan; request malformed/tidak terautentikasi/perangkat nonaktif ditolak sebelum engine, tidak menjadi attendance record. Payload audit hanya UID+Transaction ID; token tidak disimpan dalam payload.

Waktu DB dan PHP disamakan dengan zona terpilih. Zona waktu dikunci setelah ada record, sehingga histori lokal tidak bergeser tanpa migrasi. Indonesia (WIB/WITA/WIT) didukung. Tidak ada jadwal hari libur/shift, penghitungan tidak hadir, multi-tenant atau sinkronisasi offline firmware pada versi ini. Laporan menghitung transaksi sukses yang ada, bukan asumsi jumlah hari kerja.

## Operasional keamanan

Prepared statements asli, parameter pencarian terpisah, escape HTML pada output, validasi panjang/email/tanggal/UID backend, CSV formula escaping, CSRF semua mutasi website termasuk logout. Hash token/password menggunakan password_hash, verifikasi password_verify. Error umum ke pengguna, detail ke log server. .env/internal files diblokir web server. Limiter menggunakan hash nama file dan flock seluruh operasi; kegagalan storage tidak membypass limiter. Lihat DEPLOYMENT.md untuk permission, TLS, backup dan retensi.

## Riwayat kartu dan istilah tampilan

Pengelolaan kartu terikat pada detail anggota. Anggota baru wajib memiliki kartu pertama; anggota lama tanpa kartu dipertahankan dan ditandai perlu dilengkapi. Nomor fisik dan pemilik kartu tidak diedit: penggantian membuat kartu baru, menonaktifkan yang lama, menyimpan alasan/waktu/petugas serta kedua nomor kartu. History/audit wajib tersimpan dalam transaksi yang sama. Kartu bekas tidak dipindahkan ke anggota lain dan kartu yang sudah diganti tidak diaktifkan ulang. Beberapa kartu per anggota tetap didukung. Penggantian/status mengikuti izin nonaktif kartu (Owner/Admin), pendaftaran tetap tersedia untuk Operator. Viewer hanya baca.

Service kartu memakai lock pengaturan yang sama dengan scan untuk menghindari interleaving. Snapshot migrasi tidak merekonstruksi histori yang tidak diketahui. UI memakai Nomor Kartu, Kode/Kunci Perangkat, Masuk/Pulang dan Sistem Absensi Online; field database/API tetap kompatibel. Lihat MEMBERS_AND_CARDS.md.
