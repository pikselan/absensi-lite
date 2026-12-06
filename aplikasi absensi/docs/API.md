# Kontrak REST API ESP32 — v1

Base URL: `https://DOMAIN-ANDA`. Gunakan TLS valid dan verifikasi sertifikat di firmware. Jangan kirim token ke browser/pihak lain atau menyimpan token dalam log. Waktu ESP32 diabaikan; semua transaksi menggunakan waktu server.

## Isolasi instansi

**Wajib pada semua endpoint:** header `X-Tenant-Id: kantor-a`. Kode harus sesuai instansi saat perangkat didaftarkan. Tanpa kode, kode tidak dikenal/nonaktif, atau token salah instansi: ditolak (401; perangkat nonaktif tetap 403). Kode instansi bukan pengganti token. Tidak ada fallback database global. Data dan Transaction ID independen antar instansi. Lihat MULTI_TENANT.md untuk migrasi instalasi lama.

Akun web Superadmin/Admin/Anggota bukan autentikasi perangkat. Superadmin mengakses data lewat console website; token perangkat tetap hanya berlaku pada satu grup. Portal Anggota tidak memiliki endpoint mutasi atau akses daftar/CSV umum. Pergantian model role tidak mengubah format scan/heartbeat selain kewajiban kode grup yang sudah ada.

## Semua endpoint

- Metode **POST**, `Content-Type: application/json`.
- Header `X-Device-Id` dan `X-Device-Token`. Alternatif body: `device_id`, `device_token` (header diutamakan). Disarankan header.
- Health, heartbeat, dan scan semuanya memvalidasi token dan status aktif perangkat.
- Token 64 karakter hex acak; database hanya menyimpan hash. Setelah reset token, token lama tidak berlaku.
- Maksimum body 8192 byte. Default 120 request/perangkat/60 detik dan 240 request/IP/60 detik. Banyak perangkat di satu NAT perlu penyesuaian limit IP pada `api/bootstrap.php`.
- Tidak memerlukan cookie/session ataupun CSRF website. Tidak ada CORS publik.

## Health

`POST /api/v1/device/health`

Body: `{}` atau `{"firmware_version":"1.0.0"}`. Versi maksimal 50 byte.
Health juga memperbarui last seen.

Respons HTTP 200 (contoh ilustratif):

```json
{
  "success": true,
  "status": "ok",
  "message": "Perangkat terhubung.",
  "data": {
    "device_id": "ESP32-A1B2C3",
    "server_time": "2026-12-06 08:00:00",
    "server_time_iso": "2026-12-06T08:00:00+07:00",
    "timezone": "Asia/Jakarta",
    "heartbeat_interval": 60,
    "offline_after": 180
  }
}
```

## Heartbeat

`POST /api/v1/device/heartbeat`

Body dan response sama dengan health. Kirim setiap **60 detik**. Offline bila lebih dari **180 detik** tidak ada komunikasi valid; waktu tepat 180 detik masih online. Scan valid secara autentikasi juga memperbarui last seen walaupun kartunya ditolak.

## Scan

`POST /api/v1/attendance/scan`

```json
{"uid":"A1B2C3D4","transaction_id":"550e8400-e29b-41d4-a716-446655440000"}
```

UID: 4–20 karakter hex setelah normalisasi huruf besar, penghapusan spasi, titik dua, dan strip. Transaction ID: 8–64 karakter ASCII huruf, angka, `_`, `-`; gunakan UUID v4 unik per scan fisik. Simpan ID dan UID yang sama untuk setiap retry. Jangan membuat ID baru hanya karena timeout.

HTTP 200 contoh ilustratif:

```json
{
  "success": true,
  "status": "success",
  "message": "Check-in berhasil. Selamat datang, Budi.",
  "data": {
    "transaction_id": "550e8400-e29b-41d4-a716-446655440000",
    "uid": "A1B2C3D4",
    "member": {"id": 1, "member_code":"AGT-001", "full_name":"Budi", "department":"Operasional"},
    "attendance_type": "check_in",
    "is_late": false,
    "server_time": "2026-12-06 08:00:00",
    "record_id": 1
  }
}
```

`member` dapat null; ID numerik dapat berupa angka/string dari PDO. `attendance_type`: `check_in`, `check_out`, `unknown`. `server_time` adalah waktu record yang tersimpan, bukan waktu retry.

Retry ID+perangkat+UID sama: HTTP 200, `status` dan data hasil lama dipertahankan, ditambah `replayed: true`. Tidak ada record baru. ID dipakai perangkat/UID lain: HTTP 409 `transaction_conflict`, tanpa data anggota.

Penolakan bisnis juga HTTP **200**, `success:false`, dan tetap disimpan (kecuali konflik ID). Status:

| Status | Makna |
|---|---|
| success | Absensi tersimpan |
| duplicate | Anggota sudah scan sukses dalam jendela duplikat (termasuk kartu lain miliknya) |
| unknown_card | UID belum terdaftar |
| inactive_card | Kartu nonaktif |
| inactive_member | Anggota nonaktif |
| outside_window | Di luar jam absensi |
| already_checked_in | Sudah ada check-in hari yang sama |
| already_checked_out | Sudah ada check-out hari yang sama |
| invalid | UID/konfigurasi absensi tidak valid |

Jangan retry penolakan bisnis dengan ID baru secara otomatis. Retry jaringan/HTTP 500 menggunakan ID asli dengan exponential backoff dan jitter. Pada 429 tunggu minimal 60 detik. Pada 401/403 hentikan pengiriman dan minta petugas memeriksa kredensial/status perangkat.

## HTTP error

Format: `{"success":false,"status":"unauthorized","message":"..."}`. Beberapa error validasi singkat tidak memiliki message; firmware wajib memakai status/HTTP, bukan mencocokkan teks pesan.

| HTTP | Status | Penyebab |
|---|---|---|
| 400 | invalid | JSON rusak/bukan object |
| 401 | unauthorized | Kredensial tidak ada/salah |
| 403 | inactive_device | Perangkat nonaktif (tidak mencatat scan) |
| 405 | method_not_allowed | Bukan POST |
| 409 | transaction_conflict | ID sudah dipakai payload/perangkat lain |
| 413 | payload_too_large | Body terlalu besar |
| 415 | invalid_content_type | Bukan application/json |
| 422 | invalid | UID/Transaction ID/versi firmware tidak sesuai tipe/panjang |
| 426 | https_required | Koneksi tidak HTTPS (kecuali APP_ENV=local) |
| 429 | rate_limited | Melewati rate limit |
| 500 | server_error | Gagal sistem/database; retry ID asli |

Contoh uji (gunakan kredensial perangkat uji; jangan menyimpan token asli di shell history):

```sh
curl -X POST 'https://DOMAIN-ANDA/api/v1/device/health' \
  -H 'Content-Type: application/json' \
  -H "X-Tenant-Id: $TENANT_ID" \
  -H "X-Device-Id: $DEVICE_ID" -H "X-Device-Token: $DEVICE_TOKEN" -d '{}'
```

Firmware belum diimplementasikan pada repository ini.
