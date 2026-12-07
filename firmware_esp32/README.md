# Firmware ESP32 — Absensi Lite (online only)

Firmware untuk **ESP32-WROOM-32 DevKit 4 MB + RC522 + LCD20x4 I2C + satu LED merah**,
terintegrasi dengan API PHP yang sudah ada. Semua source, konfigurasi build, dan
dokumentasi firmware berada di folder ini. Tidak ada perubahan API/database website.

> **Status verifikasi, 6 Desember 2026:** source dan tes native tersedia; dua suite
> native dengan AddressSanitizer/UBSan lulus. Build target ESP32 **sudah dicoba tetapi
> terblokir pada unduhan platform/toolchain (TLS lingkungan)**, sebelum source
> dikompilasi. Belum ada `.bin` terverifikasi, flashing, atau pengujian fisik.
> Jangan memasang ke produksi sebelum cross-compile dan checklist hardware lulus.
> Tidak dilakukan commit atau push otomatis.

## Mulai dari sini

1. Baca [wiring, level tegangan, pin, library, dan API](docs/HARDWARE_AND_API.md).
   **RC522 3.3 V; pull-up LCD5 V tidak boleh langsung ke GPIO ESP32.**
2. Instal PlatformIO Core pada komputer yang dapat mengunduh paket GitHub Releases:

   ```sh
   python3 -m venv .venv
   # Linux/macOS; di Windows gunakan .venv\Scripts\activate
   . .venv/bin/activate
   python -m pip install platformio==6.1.18
   cd firmware_esp32
   ./scripts/build.sh
   # atau: pio run -e esp32dev
   ```

   Target `esp32dev`, core Arduino3.3.7, partition `huge_app` (tanpa OTA). Versi
   library dipatok di `platformio.ini`. Source tidak menyimpan SSID/token perangkat.
   Jika paket gagal diunduh, perbaiki akses jaringan/CA komputer; **jangan mematikan
   verifikasi TLS** dan jangan mengganti kode menjadi `setInsecure`.
3. Sesudah build sukses, sambungkan board dan cek port milik board:

   ```sh
   pio device list
   pio run -e esp32dev -t upload --upload-port /dev/ttyUSB0
   pio device monitor --port /dev/ttyUSB0 --baud 115200
   ```

   Port contoh harus disesuaikan (`COMx` di Windows). Jangan menjalankan erase flash
   pada perangkat yang konfigurasinya harus dipertahankan. Upload normal biasanya
   mempertahankan NVS; backup/provision ulang dengan aman jika layout flash berubah.
4. Boot pertama menampilkan SSID `Absensi-xxxxxx`, alamat `192.168.4.1`, dan kunci AP
   acak20karakter pada LCD (layar instruksi bergantian setiap7detik). Hubungkan HP
   langsung ke AP itu, abaikan peringatan “tanpa internet”, buka
   **http://192.168.4.1/**. Login **admin**, password sama dengan kunci AP di LCD.
5. Isi nama LCD, SSID/password Wi-Fi2.4GHz, URL dasar server HTTPS, Device ID dan Token
   yang dibuat dari halaman perangkat website. Token tidak bisa diambil dari firmware.
   URL contoh `https://absensi.example.id` atau `https://example.id/absensi`; tanpa
   slash terakhir, tanpa `/api/v1`, tanpa query. Jangan isi HTTP/IP untuk menghindari
   sertifikat hostname tidak cocok. Root PEM boleh kosong hanya jika server memakai
   rantai **ISRG Root X1**; selain itu pasang root CA yang benar melalui form.
6. Form menguji Wi-Fi, jam NTP untuk TLS, dan health terautentikasi. Hanya konfigurasi
   yang lolos yang disimpan ke NVS. Gagal uji tidak menghapus konfigurasi lama.
   Refresh halaman untuk pesan hasil; AP bisa tertutup setelah perangkat online.
7. Status **ONLINE** baru muncul setelah health valid. Angkat semua kartu selama
   sekitar600ms, lalu tempelkan satu kartu. Hasil dan waktu resmi ditampilkan dari
   server; satu kartu yang terus ditempel tidak menghasilkan transaksi berulang.

## Operasi

- Standby: LED mati; LCD label perangkat, ONLINE, tanggal/jam server, instruksi tap.
- Boot/koneksi/AP: LED berkedip lambat. Reconnect/error/request: berkedip cepat.
- Health20detik, heartbeat60detik. Gangguan yang terdeteksi segera menonaktifkan scan.
- Reconnect membuka AP+STA sambil mencoba jaringan lama; setelah5menit menjadi mode
  konfigurasi, tetap mencoba Wi-Fi lama berkala. Hanya health valid membuka scan lagi.
- AP maintenance tersedia90detik setelah boot jika sudah punya konfigurasi; jika
  password AP terlupa, putuskan Wi-Fi router sementara agar layar offline menampilkan
  kunci lokal. Jangan mengekspos portal ke internet. Pengguna dengan akses fisik LCD
  dianggap operator tepercaya. Tidak ada default password bersama antarperangkat.
- Jika hasil request tidak diketahui, cek catatan di website sebelum mengulang scan.
  Firmware tidak dapat menjamin hasil sudah/tidak tersimpan ketika respons terputus.
- Tidak ada penyimpanan absensi offline, daftar anggota, replay setelah reboot,
  buzzer, atau perangkat tambahan. NVS hanya konfigurasi dan kunci AP.

## Tes dan dokumen

- [Arsitektur/state/retry/keamanan](docs/ARCHITECTURE.md).
- [Hasil uji aktual, checklist bench, integrasi, dan soak](docs/TESTING.md).
- Tes native Linux (g++), gunakan ArduinoJson7.4.3 source yang dipatok:

  ```sh
  ARDUINOJSON_INCLUDE=/path/ArduinoJson/src ./scripts/test-native.sh
  ```

  Dalam workspace pengembangan ini path default mengarah ke library yang sudah
  diunduh pada `../.cache/esp32/libs/ArduinoJson-7.4.3/src`. Cache tidak didistribusikan
  sebagai firmware. Native test memakai double Preferences khusus host untuk uji
  atomic fallback; **bukan** emulasi flash ESP32 dan bukan pengganti compile target.

### Troubleshooting cepat

| Gejala | Pemeriksaan |
|---|---|
| LCD kosong/tidak terdeteksi | daya, kontras, level shifter, GND, alamat0x27/0x3f, pin21/22 |
| RC522 gagal init | 3.3V, kabel pendek, SS27/RST26/SPI18/19/23, bukan pin I2C |
| Wi-Fi tersambung tetapi OFFLINE | DNS, NTP UDP123, sertifikat CA/hostname, URL rewrite, health dan token |
| 401/403 | Device ID/token salah atau device dinonaktifkan; scan terkunci, retry health5menit |
| 429 | tunggu minimal60detik/Retry-After; jangan menambahkan polling agresif |
| HTTPS berulang kali restart | cek jaringan/server lambat, heap/stack; worker >20detik direstart aman |
| Kartu tidak langsung terbaca | angkat kartu600ms dahulu; saat offline tidak ada probe RFID |
| Gagal menyimpan | NVS/error daya; konfigurasi valid sebelumnya dipertahankan, jangan erase spontan |
