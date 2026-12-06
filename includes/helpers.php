<?php
/**
 * Absensi Lite — Helper umum (output escaping, redirect, format, dll.)
 */

declare(strict_types=1);

/** Escape output untuk mencegah XSS. Selalu pakai ini saat menampilkan data. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Redirect HTTP lalu berhenti. */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Alamat IP klien (untuk log & rate limit). */
function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return substr((string) $ip, 0, 45);
}

/**
 * Normalisasi UID kartu RFID: huruf besar, tanpa spasi/titik-dua/strip.
 * Contoh: "a1:b2-c3 d4" -> "A1B2C3D4"
 */
function normalize_uid(string $uid): string
{
    $uid = strtoupper(trim($uid));
    $uid = preg_replace('/[\s:\-]/', '', $uid) ?? '';
    return $uid;
}

/** Validasi format UID: 4–20 karakter hex (umum untuk kartu 4/7/10 byte). */
function is_valid_uid(string $uid): bool
{
    return (bool) preg_match('/^[0-9A-F]{4,20}$/', $uid);
}

/** Format tanggal-waktu untuk tampilan (Bahasa Indonesia). */
function format_datetime(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '-';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return e($datetime);
    }
    return date('d/m/Y H:i', $ts);
}

function format_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return e($date);
    }
    return date('d/m/Y', $ts);
}

/** "5 menit lalu", "2 jam lalu", dst. */
function time_ago(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return 'Belum pernah';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '-';
    }
    $diff = time() - $ts;
    if ($diff < 0) {
        return 'baru saja';
    }
    if ($diff < 60) {
        return $diff . ' detik lalu';
    }
    if ($diff < 3600) {
        return (int) ($diff / 60) . ' menit lalu';
    }
    if ($diff < 86400) {
        return (int) ($diff / 3600) . ' jam lalu';
    }
    return (int) ($diff / 86400) . ' hari lalu';
}

/** Pesan flash (notifikasi sukses/gagal) disimpan di session. */
function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

/** Ambil parameter GET sebagai string ter-trim (untuk filter/pencarian). */
function get_param(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/** Ambil parameter POST sebagai string ter-trim. */
function post_param(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

/** Hitung halaman & offset untuk pagination. */
function pagination_params(int $defaultPerPage = 15): array
{
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = (int) ($_GET['per_page'] ?? $defaultPerPage);
    $perPage = in_array($perPage, [10, 15, 25, 50], true) ? $perPage : $defaultPerPage;
    return [$page, $perPage, ($page - 1) * $perPage];
}

/** Bangun query string untuk link pagination (mempertahankan filter). */
function page_url(int $page): string
{
    $params = $_GET;
    $params['page'] = $page;
    return '?' . http_build_query($params);
}

/** Label status perangkat: online jika heartbeat < DEVICE_OFFLINE_AFTER detik. */
function device_status(?string $lastSeenAt): string
{
    if ($lastSeenAt === null || $lastSeenAt === '') {
        return 'offline';
    }
    $ts = strtotime($lastSeenAt);
    if ($ts === false) {
        return 'offline';
    }
    return (time() - $ts) <= DEVICE_OFFLINE_AFTER ? 'online' : 'offline';
}

/** Generate Device ID acak, mis. ESP32-A1B2C3 */
function generate_device_id(): string
{
    return 'ABS-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
}

/** Generate token perangkat acak & aman (hanya ditampilkan sekali). */
function generate_device_token(): string
{
    return bin2hex(random_bytes(32)); // 64 karakter hex
}

/** Generate Transaction ID unik untuk ESP32 (UUID v4). */
function generate_transaction_id(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/** Friendly presentation only: stored/API status values remain unchanged. */
function attendance_status_label(string $status): string
{
    return [
        'success'=>'Berhasil','duplicate'=>'Pembacaan berulang','unknown_card'=>'Kartu belum terdaftar',
        'inactive_card'=>'Kartu nonaktif','inactive_member'=>'Anggota nonaktif','inactive_device'=>'Perangkat nonaktif',
        'outside_window'=>'Di luar jadwal','already_checked_in'=>'Sudah absen masuk',
        'already_checked_out'=>'Sudah absen pulang','invalid'=>'Tidak valid',
    ][$status] ?? 'Tidak berhasil';
}

function activity_action_label(string $action): string
{
    return [
        'login'=>'Masuk aplikasi','logout'=>'Keluar aplikasi',
        'member.create'=>'Anggota ditambahkan','member.update'=>'Data anggota diubah',
        'member.activate'=>'Anggota diaktifkan','member.deactivate'=>'Anggota dinonaktifkan',
        'card.create'=>'Kartu didaftarkan','card.update'=>'Data kartu diubah (catatan lama)',
        'card.activate'=>'Kartu diaktifkan','card.deactivate'=>'Kartu dinonaktifkan',
        'card.registered'=>'Kartu didaftarkan','card.replaced'=>'Kartu diganti',
        'card.activated'=>'Kartu diaktifkan','card.deactivated'=>'Kartu dinonaktifkan',
        'device.create'=>'Perangkat didaftarkan','device.update'=>'Data perangkat diubah',
        'device.activate'=>'Perangkat diaktifkan','device.deactivate'=>'Perangkat dinonaktifkan',
        'device.reset_token'=>'Kunci perangkat diganti','settings.update'=>'Pengaturan diubah',
        'user.create'=>'Akun ditambahkan','user.update'=>'Akun diperbarui',
        'user.reset_password'=>'Kata sandi diganti','reports.export'=>'Laporan diunduh',
    ][$action] ?? 'Aktivitas lainnya';
}
