<?php
/**
 * Absensi Lite — Proteksi CSRF untuk form website.
 * Token disimpan di session dan divalidasi pada setiap POST.
 */

declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

/** Field hidden CSRF untuk dimasukkan ke dalam <form method="post">. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_validate(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || $token === '') {
        return false;
    }
    return hash_equals(csrf_token(), $token);
}

/** Validasi CSRF; jika gagal, tampilkan pesan & berhenti. */
function csrf_require(): void
{
    if (!csrf_validate()) {
        http_response_code(419);
        exit('Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.');
    }
}
