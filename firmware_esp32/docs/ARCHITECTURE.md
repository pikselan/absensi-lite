# Tahap 2–7 — arsitektur dan batas keselamatan

## Modul

- `include/HardwareConfig.h`: seluruh pin, polaritas LED, ukuran/alamat LCD.
- `include/Policy.h`: state dan timer wrap-safe, gerbang online, umur/batas retry.
- `include/DeviceConfig.h`: konfigurasi berukuran tetap, validasi, CRC.
- `include/TrustAnchor.h`: sertifikat publik ISRG Root X1 (bukan rahasia).
- `src/ConfigStore.h`: NVS dua slot dengan versi/generasi dan CRC, kunci AP acak.
- `src/DisplayManager.h`: LCD baris-differential maksimum10Hz, LED berbasis millis.
- `src/PortalManager.h`: AP+STA, task HTTP terpisah, Digest auth, CSRF.
- `src/ApiClient.h`, `src/Protocol.h`: task HTTPS, buffer respons maksimum4096 byte,
  parser JSON kedalaman6, validasi HTTP/schema/korelasi dan hasil terstruktur.
- `src/RfidManager.h`: baca UID, wakeup/select/halt, wajib kartu diangkat.
- `src/main.cpp`: koordinator state, semua keputusan bisnis dan timer di loop.

`firmware_esp32.ino` hanya entry sketch kosong untuk struktur Arduino; fungsi
setup/loop sebenarnya di src/main.cpp. Build yang didokumentasikan adalah PlatformIO.

## Transisi

```
BOOT -> INIT_HARDWARE -> CHECK_CONFIG
  config tidak ada -> AP_MODE
  config valid -> WIFI_CONNECTING -> SERVER_CHECK -> STANDBY
STANDBY -> RFID_READING -> ATTENDANCE_REQUEST -> ATTENDANCE_RESULT -> STANDBY
fault transport/schema/server -> RECONNECT (AP+STA, scan terkunci)
RECONNECT >= 5 menit -> AP_MODE (retry jaringan lama setiap 60 detik)
AP_MODE -> kandidat Wi-Fi -> health -> simpan -> STANDBY
kandidat gagal -> konfigurasi lama / AP_MODE
kegagalan peripheral/NVS/task -> ERROR (periksa hardware lalu restart)
```

Health20detik, heartbeat60detik; validasi server kedaluwarsa bila >180detik.
Wi-Fi tersambung saja **tidak cukup**. Status200 saja juga tidak cukup.
Setiap fault terdeteksi menutup gerbang; event Wi-Fi disconnect memicu latch atomic
ke loop, menghapus transaksi volatile dan membatalkan generasi respons lama.
Tidak mungkin mendeteksi padamnya internet seketika tanpa observasi: jeda deteksi
maksimum lazimnya interval health + timeout request; begitu fault teramati, tidak
ada pembacaan RFID baru. Selama worker sibuk, tidak menerima scan baru.

Saat boot, AP tersedia90detik untuk pemeliharaan; saat belum punya konfigurasi atau
reconnect, AP tetap terbuka (WPA2, bukan open AP). Setelah kembali online dan lewat
jendela boot, AP ditutup. Setelah5menit gagal, interval mencoba Wi-Fi lama60detik,
sebelumnya10detik setelah percobaan koneksi20detik selesai. Kandidat diuji maksimal
75detik di luar waktu worker yang sedang diselesaikan, tidak menghapus NVS lama.
NTP diberi30detik; kegagalan NTP tidak mengizinkan TLS insecure.

## Idempotensi, bukan offline queue

Satu deteksi kartu baru menghasilkan UUIDv4 acak hardware dan UID uppercase hex.
Keduanya hanya berada di RAM. Hold suppression memerlukan sekitar600ms tidak ada
kartu sebelum penerimaan berikutnya, termasuk sesudah boot/reconnect. Selama offline
bahkan probe RFID tidak dilakukan. Tidak ada pencatatan UID ke flash/NVS, list anggota,
RTC offline, cache absensi, atau replay setelah reboot.

Jika respons scan timeout/5xx/rusak sedangkan Wi-Fi masih tersambung, simpan **hanya
interaksi yang sedang berjalan**, maksimal18detik dari scan. Kunci scan, tunggu
1–2detik jitter, lakukan health lagi. Hanya health valid dapat mengizinkan **satu**
resend dengan UID+UUID sama. Health gagal, Wi-Fi hilang, batas waktu lewat,
konfigurasi berubah, atau restart: buang interaksi itu. Hasil tidak diketahui bukan
keberhasilan; operator harus memeriksa website. Hasil bisnis valid tidak diulang.
Jika server sudah commit tetapi respons hilang, pengulangan ID yang sama membaca
record semula melalui kontrak backend. Tidak pernah membuat UUID baru untuk retry.

## Responsivitas dan recovery

Loop memakai millis wrap-safe dan yield1ms. HTTPClient/TLS berada di task `https`
prioritas1 dengan stack14KiB; WebServer sinkron juga dipindah ke task `portal`
stack12KiB supaya klien browser lambat tidak memblokir RFID/LED/watchdog di loop.
Tidak ada akses bersamaan ke WebServer dari task loop. Candidate/status portal
dilindungi mutex; loop tidak memegang mutex saat operasi jaringan/NVS.

Koneksi TCP4detik, handshake TLS5detik, timeout stream4detik. Worker HTTPS yang
masih sibuk setelah20detik menyebabkan restart terkontrol; tidak menyalin transaksi
ke storage. Task loop terdaftar watchdog30detik. Jangan menonaktifkan watchdog
untuk menutupi masalah. Driver RC522 memiliki timeout transceive pendek bawaan;
instruksi hardware bisa menahan loop puluhan ms, bukan operasi jaringan panjang.
LCD hanya menulis baris berubah, Wire timeout25ms. Dua scratch record NVS berada
di objek statis, bukan stack loop8KiB. Queue request kapasitas1 adalah mailbox
worker untuk operasi saat ini, **bukan antrean absensi offline**.

Semua client HTTP diakhiri dengan `end()` dan TLS `stop()`. Redirect ditolak,
respons dibatasi, schema tak dikenali dianggap fault. Stack/heap high-water dan
uji soak tetap wajib pada board nyata: batas waktu per baca tidak menjamin total
response selesai jika server mengirim sedikit-sedikit; batas20detik memulihkan kasus itu.

## Kredensial dan keamanan

Kunci AP20karakter acak (100bit) dibuat sekali, disimpan NVS, ditampilkan hanya pada
LCD saat konfigurasi/offline. Username `admin`, password login sama dengan kunci AP.
WPA2-PSK minimum8karakter terpenuhi. Portal hanya melayani koneksi ke alamat interface
AP, bukan interface STA. Digest auth + CSRF per boot + anti-frame + no-store; tidak
ada token di HTML/LCD/serial. Portal bukan HTTPS: hanya gunakan link lokal WPA2
langsung ke ESP32, jangan melalui jaringan umum atau meneruskan port ke internet.
Siapa pun yang bisa membaca LCD dianggap operator lokal tepercaya. Digest tidak
melindungi dari operator lain yang juga mengetahui PSK; ini bukan portal multi-user.

Konfigurasi tersimpan dalam namespace NVS `absensi`, slot `cfg0/cfg1`; CRC mendeteksi
kerusakan, bukan enkripsi. Kandidat tidak disimpan sebelum Wi-Fi **dan health** valid.
Penulisan ke slot bergantian, dibaca/verifikasi kembali; slot sebelumnya tetap utuh
jika gagal/terpotong. Format record magic0x41425331 bersifat versi1; perubahan layout
harus memakai migrasi/versi baru, bukan menafsirkan kredensial lama sebagai layout baru.
NVS standar tidak melindungi dari pembacaan flash fisik: untuk deployment berisiko,
aktifkan flash encryption + secure boot melalui proses provisioning ESP-IDF resmi
(dan simpan kunci di luar repository). Jangan mengaku Preferences otomatis terenkripsi.

Default root CA ISRG Root X1 hanya untuk rantai yang cocok. Portal dapat menerima
root PEM lain maksimal4096byte. Tidak ada `setInsecure`, fingerprint tanpa hostname,
atau HTTP fallback. CA kosong menggunakan default, bukan menonaktifkan verifikasi.
Nama host diperiksa oleh NetworkClientSecure; CA salah/kedaluwarsa/hostname beda
harus gagal. NTP standar bukan sumber waktu terautentikasi; jaringan provisioning
harus tepercaya. Sinkron NTP diperlukan pada boot sebelum TLS, waktu server dari
health hanya dipakai LCD. Rotasi token dilakukan di website lalu lewat portal lokal.
