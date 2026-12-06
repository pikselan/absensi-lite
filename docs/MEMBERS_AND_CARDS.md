# Anggota & Kartu — penggunaan dan pembaruan

## Satu menu

Menu Anggota dan Kartu RFID kini menjadi **Anggota & Kartu**. Cari nama, kode anggota, departemen, atau nomor kartu; daftar menampilkan kartu yang dimiliki dan statusnya. Klik **Kartu & riwayat** untuk mengelola kartu anggota tersebut. Menu perangkat menggunakan istilah **Perangkat Absensi**, dan identitas aplikasi menyebut **Sistem Absensi Online**.

- Anggota baru didaftarkan bersama **nomor kartu pertama**. Keduanya disimpan dalam satu transaksi: gagal nomor kartu/kode anggota/riwayat berarti tidak ada anggota atau kartu yang tersimpan sebagian.
- Satu anggota tetap dapat memiliki beberapa kartu (termasuk data lama). Pendaftaran tambahan dilakukan dari detail anggota, bukan menu kartu terpisah. Setiap kartu selalu terikat ke anggota melalui foreign key.
- Anggota lama yang belum memiliki kartu tidak dihapus dan tidak diberi nomor buatan. Ditandai **Belum ada kartu — lengkapi**, lalu petugas mendaftarkan kartu yang benar.
- Nomor kartu di layar adalah UID pada kontrak API. Bentuk request/response, nama field API dan token perangkat tidak diubah. Kode perangkat baru memakai awalan ABS-; kode lama tidak diubah agar perangkat yang sudah terdaftar tetap bekerja.

## Kartu hilang/rusak

1. Cari anggota, buka Kartu & riwayat.
2. Di kartu lama pilih **Ganti kartu**, isi nomor kartu baru dan alasan, misalnya “Kartu hilang”.
3. Simpan. Kartu lama dinonaktifkan, kartu baru terdaftar aktif pada anggota yang sama, dan perubahan dicatat lengkap. Kartu yang sudah diblokir sementara juga dapat diganti selama belum pernah digantikan.
4. Nomor, pemilik, dan baris kartu lama **tidak ditimpa/dipindahkan**. Record absensi sebelumnya tetap menunjuk kartu/anggota/waktu semula. Kartu lama ditolak pada scan berikutnya. Retry Transaction ID absensi yang sudah diproses tetap mengembalikan hasil lama sesuai kontrak idempotensi.
5. Kartu yang sudah diganti tidak dapat diaktifkan kembali, bahkan jika ditemukan, untuk menghindari dua kartu pengganti yang tidak terkontrol.

Nonaktif/aktif sementara juga memerlukan alasan dan dicatat. Kartu yang hanya dinonaktifkan sementara (belum diganti) dapat diaktifkan lagi ketika anggota aktif. Jika perlu kartu tambahan tanpa mengganti yang lama, gunakan **Tambah kartu**; ini sengaja tidak menonaktifkan kartu lain.

Nomor kartu unik sepanjang data tersimpan, termasuk kartu nonaktif. Tidak ada pengalihan kartu bekas ke anggota lain atau pengeditan nomor fisik kartu; perubahan itu dapat mengaburkan histori. Gunakan kartu baru untuk anggota lain. Label kartu lama tetap ditampilkan.

## Riwayat yang dapat dilihat

Detail anggota menampilkan perubahan berhalaman: waktu server, jenis tindakan, nomor sebelumnya, nomor sesudahnya, alasan dan petugas. Pendaftaran, penggantian dan perubahan status selalu menyimpan `card_history` serta audit umum **di dalam transaksi yang sama**. Gagal menulis salah satu catatan membatalkan seluruh perubahan, bukan menampilkan sukses palsu. Tidak ada UI untuk mengedit/menghapus riwayat.

Owner/Admin dapat menambah/mengganti/aktif/nonaktif sesuai izin. Operator dapat mendaftarkan anggota/kartu dan kartu tambahan, tetapi **tidak** mengganti atau mengubah status kartu karena itu menonaktifkan kartu lama. Viewer hanya melihat data/riwayat. POST langsung tetap diperiksa izin dan CSRF. Hak akses tidak berubah menjadi sistem role lain.

Tautan lama `cards.php` diarahkan ke menu gabungan (termasuk tautan edit kartu ke pemiliknya). POST lama ditolak 405 agar tidak bisa mengubah nomor/pemilik dan melewati pencatatan riwayat.

## Instalasi baru

Tabel `card_history` sudah ada di `database/schema.sql`, sehingga `php database/install.php` pada database kosong menyediakan fitur ini. Jangan jalankan installer pada database yang sudah berisi data.

## Upgrade database yang sudah digunakan

Tidak ada migrasi/backup produksi yang dijalankan dari sandbox. Lakukan di staging dulu, lalu:

1. Aktifkan maintenance untuk website/perangkat. Backup konsisten DB, `.env`, dan konfigurasi server ke lokasi privat di luar document root. **Uji restore** terpisah. Jangan menimpa `.env` lama.
2. Gunakan kredensial migrasi yang hanya berhak database aplikasi. Dari root aplikasi jalankan:

   ```sh
   php database/migrate-card-history.php --backup-confirmed
   ```

   Opsi tersebut hanya pengakuan operator bahwa backup selesai; **tidak membuat backup otomatis**.
3. Script menambah tabel riwayat, lalu mencatat snapshot kepemilikan kartu lama yang belum punya riwayat. Tidak menghapus/mengubah anggota, kartu, status kartu, absensi, ID, UID atau token perangkat. Anggota tanpa kartu tetap dipertahankan.
4. Snapshot diberi jenis **Pencatatan data lama**, petugas tidak diketahui, dan waktu saat migrasi. Ini **bukan** riwayat masa lalu yang direkonstruksi: kejadian ganti kartu sebelum fitur ini mungkin tidak tersedia. Audit lama tetap disimpan apa adanya.
5. Rerun tidak menggandakan baseline. DDL MySQL tidak atomik; jika gagal, periksa penyebab dan ulangi setelah diperbaiki, jangan drop tabel/data produksi. Tanpa tabel riwayat, aplikasi tetap bisa membaca data lama tetapi memblokir pendaftaran/perubahan kartu dan menampilkan pemberitahuan.
6. Bandingkan hitungan/sampel anggota, kartu, status, dan absensi sebelum/sesudah. Uji ganti kartu, kartu lama ditolak, kartu baru dikenali, audit/waktu/petugas benar, dan pembatasan role. Lalu buka maintenance.
7. Hapus hak DDL dari user runtime. Bila memakai grant per tabel, riwayat cukup SELECT/INSERT (tanpa UPDATE/DELETE); anggota/kartu tetap sesuai operasi aplikasi. Audit umum juga memerlukan INSERT.

## Konsistensi dan batas pengujian

Perubahan kartu mengunci singleton pengaturan yang sama dengan engine scan sebelum mengunci anggota/kartu, sehingga pergantian dan pencatatan absensi terserialisasi. Unique UID dan foreign key tetap menjadi perlindungan DB. Integrasi MySQL, race/concurrency dan browser produksi tetap perlu diuji di target; lihat TESTING.md untuk hasil tes SQLite/WebAssembly yang sudah dijalankan.
