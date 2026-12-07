# Tahap 1 — keputusan hardware, library, dan kontrak

Target: **ESP32 DevKit klasik / ESP32-WROOM-32, flash 4 MB**, bukan C3/S2/S3.
Semua GPIO berada di `include/HardwareConfig.h`. Jangan ganti GPIO tanpa meninjau
pin boot/flash dan konflik bus. Tidak ada buzzer, RTC, OLED, LED hijau, atau kartu SD.

## Wiring

| Modul | Pin modul | ESP32 |
|---|---|---|
| RC522 | 3.3V | 3V3, **bukan 5 V** |
| RC522 | GND | GND bersama |
| RC522 | SDA / SS (bukan I2C SDA) | GPIO27 |
| RC522 | RST | GPIO26 |
| RC522 | SCK | GPIO18 |
| RC522 | MISO | GPIO19 |
| RC522 | MOSI | GPIO23 |
| RC522 | IRQ | tidak disambung |
| LCD backpack | SDA | GPIO21 melalui level shifter bila bus 5 V |
| LCD backpack | SCL | GPIO22 melalui level shifter bila bus 5 V |
| LCD backpack | GND | GND bersama |
| LCD backpack | VCC | sesuai spesifikasi modul; banyak LCD 20x4 membutuhkan 5 V |
| LED merah | anoda | GPIO25 melalui resistor 330–1000 ohm |
| LED merah | katoda | GND |

**Bahaya kelistrikan:** GPIO ESP32 tidak toleran 5 V. Backpack PCF8574 lazimnya
memiliki pull-up SDA/SCL ke VCC 5 V. Jangan menghubungkannya langsung ke ESP32.
Gunakan level shifter I2C bidirectional 3.3/5 V dengan pull-up yang benar,
atau modul yang secara resmi mendukung bus 3.3 V. Menurunkan pull-up saja belum
menjamin ambang logika PCF8574 yang dipasok 5 V terpenuhi. Jangan menjanjikan LCD
5 V akan stabil pada 3.3 V. Level shifter/resistor adalah komponen antarmuka daya,
bukan perangkat fungsional tambahan. Cek tegangan dengan multimeter sebelum sambung.
Gunakan suplai USB stabil, kabel SPI pendek, dan ground bersama. Atur trimpot kontras.

LCD default `0x27`; ubah `LCD_ADDRESS` ke `0x3f` sesuai backpack atau `0` untuk
autodeteksi hd44780. Driver `hd44780_I2Cexp` mendeteksi pemetaan pin expander.
Inisialisasi RC522 melakukan soft reset library (maksimum sekitar 150 ms saat boot),
bukan operasi berkala di loop. GPIO RST ditahan HIGH sebelum inisialisasi.

## Versi yang dipatok

- PlatformIO Core 6.1.18.
- pioarduino platform-espressif32 **55.03.37**, Arduino-ESP32 **3.3.7** / ESP-IDF 5.5.
- OSSLibraries **Arduino_MFRC522v2 2.0.6** (penerus driver RC522 lama).
- duinoWitchery **hd44780 1.3.2**.
- bblanchon **ArduinoJson 7.4.3**.
- WiFi, WebServer, Preferences, HTTPClient, NetworkClientSecure, SPI, Wire, FreeRTOS:
  bawaan core ESP32 yang sama. Tidak ada library autentikasi/penyimpanan cloud lain.

Versi dipatok sebagai target reproducible; **bukan klaim bahwa target sudah berhasil
cross-compile di sandbox**. Hasil tes aktual dicatat di `TESTING.md`.

## API aktual, tanpa modifikasi backend

Diperiksa terhadap `api/bootstrap.php`, `api/device_auth.php`, ketiga endpoint PHP,
`src/AttendanceEngine.php`, dan aturan rewrite `.htaccess`, bukan asumsi dokumen saja.

Semua request POST HTTPS, `Content-Type: application/json`, header
`X-Device-Id` dan `X-Device-Token`. URL dasar tanpa `/` terakhir; subdirektori boleh.
Tidak mengirim kode grup atau timestamp perangkat. Redirect **tidak diikuti** agar
kredensial tidak bocor ke host redirect dan agar konfigurasi URL salah terlihat.

| Path relatif URL dasar | Body | Respons valid |
|---|---|---|
| `/api/v1/device/health` | `firmware_version` | HTTP200, `success:true`, `status:ok`, data dengan Device ID cocok dan waktu server |
| `/api/v1/device/heartbeat` | `firmware_version` | sama dengan health |
| `/api/v1/attendance/scan` | `firmware_version`, `uid`, `transaction_id` | HTTP200 dengan schema dan status bisnis valid; UID/ID transaksi harus cocok |

**HTTP200 bukan selalu absensi berhasil.** Status `success` saja berarti absensi sukses.
`duplicate`, `unknown_card`, `inactive_card`, `inactive_member`, `outside_window`,
`already_checked_in`, `already_checked_out`, `invalid` merupakan hasil bisnis final,
tidak pernah di-retry otomatis. Replay idempotent mempertahankan status awal, dengan
`replayed:true`; tidak dianggap transaksi baru. Status409 bukan alasan membuat ID baru.
Respons scan mesti berisi record_id positif, server_time, attendance_type dan korelasi ID.

Health tidak mengirim nama perangkat: `displayName` adalah label lokal dari portal,
bukan nama yang diklaim dibaca dari server. Waktu LCD berasal dari wall time health,
dijalankan dengan millis di antara health, lalu dikoreksi health berikutnya. Waktu
hasil absensi **langsung** dari `data.server_time`; replay bisa berwaktu lama. NTP hanya
untuk validitas tanggal TLS. VPS/backend satu-satunya pembuat waktu absensi resmi.

401/403 menghentikan scan, membuka AP, dan menahan health 5 menit (atau sampai
kandidat konfigurasi baru diajukan). 429 menunggu minimal60 detik atau Retry-After
numerik sampai3600 detik. 5xx, timeout, HTML, JSON rusak, schema tak sesuai, sertifikat
salah, atau HTTP redirect menutup gerbang online. Pembaruan `last_seen` tetap milik
backend. Firmware tidak membuat endpoint, tabel, atau kontrak tambahan.
