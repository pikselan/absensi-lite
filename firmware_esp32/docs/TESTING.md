# Tahap 8 — bukti uji dan acceptance checklist

## Hasil aktual: 2026-12-06

| Pemeriksaan | Hasil |
|---|---|
| Analisis kontrak dari source PHP aktual | selesai, tanpa perubahan backend |
| Library RFID/LCD/JSON dipatok dan source diperiksa | selesai |
| Native policy/protocol (g++17, -Wall -Wextra -Werror, ASan+UBSan) | **PASS** |
| Native ConfigStore dengan double Preferences (ASan+UBSan) | **PASS** |
| PlatformIO Core6.1.18 | terinstal di cache workspace |
| `pio run -d firmware_esp32` | **BLOCKED** saat instalasi platform, belum compile source |
| Cross-compile Xtensa/link/ukuran flash/RAM | **belum terverifikasi** |
| Flash/serial/LCD/RFID/Wi-Fi/AP/TLS di ESP32 asli | **belum diuji**, board tidak terhubung |
| Integrasi live VPS dan soak24jam | **belum diuji**, tidak memakai kredensial produksi |

Build berhenti saat mengunduh
`https://github.com/pioarduino/platform-espressif32/releases/download/55.03.37/platform-espressif32.zip`:
`SSLCertVerificationError: unable to get local issuer certificate`.
Percobaan dengan CA bundle sistem juga gagal. Unduhan aset rilis Espressif sebelumnya
juga gagal pada host redirect aset; API GitHub/codeload untuk source berhasil.
Tidak ada pengabaian TLS, artefak bin palsu, atau klaim uji hardware berhasil.

Perintah uji yang berhasil di sandbox:

```sh
firmware_esp32/scripts/test-native.sh
```

Suite policy/protocol menguji wraparound millis, health gate Wi-Fi/server,
kedaluwarsa180detik, retry maksimal1 dan umur18detik, validasi konfigurasi/URL HTTPS,
header-injection/control-character guard, root CA format, CRC32 known vector,
health cocok/salah Device ID, HTML, korelasi UID/transaksi, replay sukses,
seluruh8 status penolakan bisnis HTTP200, dan konflik409.

Suite NVS menjalankan **kode ConfigStore asli** dengan Preferences host-double:
NVS kosong, simpan/restart, write gagal, write terpotong, promosi valid,
korupsi CRC newest slot/fallback, kandidat invalid, dan persistensi kunci AP.
Ini tidak membuktikan perilaku power-loss flash asli; bench test masih wajib.

## Urutan uji sebelum produksi

Jalankan berurutan dan catat versi board/core, hasil build/ukuran image, log tanpa
rahasia, serta screenshot LCD bila perlu. Gunakan staging backend dan data dummy;
jangan merusak/menghapus data produksi demi pengujian.

### 1. Build dan kelistrikan

- [ ] `pio run -e esp32dev` sukses dengan versi persis platformio.ini.
- [ ] Catat flash/RAM, stack high-water task loop/https/portal dan minimum free heap.
- [ ] Board benar ESP32 klasik4MB, partition huge_app; semua GPIO sesuai config.
- [ ] Ukur SDA/SCL sisi ESP32 <=3.3V, RC5223.3V, GND bersama, LED seri resistor.
- [ ] Init LCD berhasil, empat baris terbaca, alamat backpack tepat, tidak berkedip
      karena clear berulang. RC522 hilang menghasilkan ERROR, tidak mengizinkan scan.
- [ ] LED lambat saat boot, mati standby, cepat saat reconnect/error/request.

### 2. Konfigurasi/AP dan NVS

- [ ] First boot NVS kosong membuka AP berpassword unik, tidak mencatat scan.
- [ ] Tanpa login, login salah, CSRF hilang/salah, request dari sisi STA ditolak.
- [ ] Form di HP responsif; token/password tidak dimunculkan ulang di HTML atau log.
- [ ] SSID salah, password salah, URL HTTP, URL dengan query/userinfo, CA salah,
      token salah, device nonaktif: kandidat tidak dipromosikan.
- [ ] Setelah kegagalan kandidat, reboot masih memuat konfigurasi lama valid.
- [ ] Putus daya saat penulisan kandidat terverifikasi: minimal salah satu slot
      tetap valid; ulang beberapa kali pada staging device.
- [ ] Uji batas panjang input dan request besar/slow-client. WebServer core mem-parsing
      request sebelum callback form; batas7000byte/field diterapkan oleh aplikasi
      **setelah parsing**. Ini bukan jaminan batas heap parser terhadap klien jahat
      yang sudah mengetahui PSK AP. Portal tidak boleh diekspos ke jaringan umum;
      untuk threat model operator lokal berbahaya, parser pre-body limit perlu
      hardening sebelum produksi. Pengujian ini belum dilakukan pada board.
- [ ] AP tertutup sesudah online dan lewat90detik; boot window dapat dipakai dengan
      password yang diketahui; offline menampilkan kembali kunci LCD.

### 3. TLS dan kontrak server

- [ ] Jam boot belum valid: NTP dulu, tidak scan. Blok UDP123: tetap OFFLINE.
- [ ] Sertifikat CA valid+hostname cocok: health valid membuka ONLINE.
- [ ] CA salah, sertifikat expired, hostname salah, self-signed tanpa CA sendiri,
      redirect HTTP301/302, HTML HTTP200, JSON invalid, device_id tidak cocok:
      tetap OFFLINE, tidak membaca kartu. Jangan menambah setInsecure.
- [ ] NTP bukan waktu absensi. Ubah waktu lokal/perangkat, cek waktu catatan website
      tetap dibuat VPS; restore clock staging sesudah tes.
- [ ] Health setiap20detik, heartbeat60detik, auth gagal/403 backoff5menit,
      429 minimal60detik dan Retry-After numerik dihormati.

### 4. RFID dan hasil absensi

- [ ] UID4/7/10byte dikirim uppercase hex; setiap scan baru UUIDv4 baru.
- [ ] Pertahankan kartu10detik: satu transaksi; angkat600ms lalu scan: transaksi baru.
- [ ] Kartu yang sudah ada saat boot/reconnect harus diangkat sebelum dapat scan.
- [ ] Tampilkan sukses masuk, pulang, terlambat, nama dan server_time.
- [ ] Uji unknown_card/inactive_card/inactive_member/outside_window/duplicate/
      already_checked_in/already_checked_out/invalid: tidak ditampilkan sukses,
      tidak ada retry bisnis otomatis.
- [ ] Health/heartbeat dan request berjalan tidak menerima scan kedua.

### 5. Gangguan, idempotensi dan recovery

- [ ] Cabut koneksi router: scan berhenti begitu event disconnect terdeteksi;
      LED cepat dan AP tersedia. Tidak ada absensi di NVS/flash.
- [ ] Wi-Fi tetap tersambung tetapi VPS/DNS/TLS/HTTP gagal: scan terkunci saat fault
      teramati; tidak menampilkan ONLINE hanya karena Wi-Fi ada.
- [ ] Setelah5menit offline masuk AP_MODE, masih mencoba Wi-Fi lama60detik.
- [ ] Koneksi pulih: tidak menerima scan sebelum health sukses, tidak mengirim scan lama.
- [ ] Staging proxy memutus respons **setelah commit scan** sambil Wi-Fi tetap hidup:
      health ulang lalu maksimal1 retry, UID+transaction_id identik, jumlah record1,
      response `replayed:true`, waktu hasil tetap waktu record asli.
- [ ] Putus Wi-Fi, gagalkan health, lewat18detik, atau restart saat ambiguity:
      transaksi RAM dibuang; tidak replay setelah koneksi/boot kembali.
- [ ] Konflik409/422/401/403/429 tidak membuat transaction_id pengganti otomatis.
- [ ] Endpoint hang/slow-drip: LED dan UI loop tetap berjalan, HTTPS worker20detik
      terpulihkan dengan restart; tidak ada offline queue.
- [ ] Soak24jam termasuk gangguan jaringan, kandidat gagal, beberapa kartu dan health:
      tidak ada tren kebocoran heap, stack overflow, reset tak terjelaskan, atau
      flash write berkala di standby. Catat frekuensi reset dan alasan reset.

## Batas kelulusan

Native tests lulus **tidak cukup** untuk menyatakan firmware siap produksi.
Cross-compile, pengujian listrik, portal, TLS negatif, idempotensi end-to-end, dan
soak di atas harus lulus di hardware sebenarnya. Blocker download tidak ditutupi
dengan memalsukan source stub sebagai build ESP32. Seluruh perubahan tetap lokal;
tidak ada commit/push otomatis.
