<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

/** Registry hanya dari file privat administrator; tidak pernah dari nama DB kiriman klien. */
function tenant_registry(): array
{
    $file = env('TENANTS_FILE', __DIR__ . '/tenants.json');
    if (!is_file($file)) {
        // Explicit compatibility for the original single-group .env. Never fallback
        // when a registry path was explicitly set, or when its JSON is invalid.
        if (env('TENANTS_FILE') !== '' || env('DB_NAME') === '') { throw new RuntimeException('Registry grup belum dikonfigurasi.'); }
        $registry = [env('LEGACY_GROUP_CODE','utama') => [
            'name'=>env('APP_NAME','Grup Utama'),'active'=>true,
            'db_host'=>env('DB_HOST','127.0.0.1'),'db_port'=>env('DB_PORT','3306'),
            'db_name'=>env('DB_NAME'),'db_user'=>env('DB_USER'),'db_pass'=>env('DB_PASS'),
        ]];
    } else { $registry = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR); }
    if (!is_array($registry) || !$registry) { throw new RuntimeException('Registry instansi kosong.'); }
    $databases = [];
    foreach ($registry as $slug => $entry) {
        if (!is_string($slug) || !valid_tenant_slug($slug) || !is_array($entry)) {
            throw new RuntimeException('Registry instansi tidak valid.');
        }
        foreach (['name','db_host','db_port','db_name','db_user','db_pass'] as $field) {
            if (!isset($entry[$field]) || !is_string($entry[$field])) { throw new RuntimeException('Konfigurasi instansi tidak lengkap.'); }
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $entry['db_name']) || !ctype_digit($entry['db_port']) || preg_match('/[;\x00-\x1F]/', $entry['db_host'])) {
            throw new RuntimeException('Konfigurasi koneksi instansi tidak valid.');
        }
        $identity = strtolower($entry['db_host']) . ':' . $entry['db_port'] . '/' . strtolower($entry['db_name']);
        if (isset($databases[$identity])) { throw new RuntimeException('Dua instansi tidak boleh menunjuk database yang sama.'); }
        $controlIdentity = strtolower(env('CONTROL_DB_HOST','127.0.0.1')) . ':' . env('CONTROL_DB_PORT','3306') . '/' . strtolower(env('CONTROL_DB_NAME'));
        if (env('CONTROL_DB_NAME') !== '' && $identity === $controlIdentity) { throw new RuntimeException('Database platform wajib terpisah dari database grup.'); }
        $databases[$identity] = true;
    }
    return $registry;
}

function valid_tenant_slug($slug): bool
{
    return is_string($slug) && (bool) preg_match('/^[a-z0-9][a-z0-9-]{1,49}$/D', $slug);
}

/** Konteks immutable per request; session hanya diisi setelah login berhasil. */
function tenant_context(?string $select = null): array
{
    static $context = null;
    if ($select !== null) {
        if ($context !== null && $context['slug'] !== $select) { throw new RuntimeException('Pergantian instansi dalam request ditolak.'); }
        $registry = tenant_registry();
        if (!valid_tenant_slug($select) || !isset($registry[$select]) || (($registry[$select]['active'] ?? true) !== true && !(function_exists('is_superadmin') && is_superadmin()))) {
            throw new DomainException('Instansi tidak tersedia.');
        }
        $context = array_merge($registry[$select], ['slug' => $select]);
    }
    if ($context === null) {
        $slug = PHP_SAPI === 'cli' ? env('TENANT_ID') : ($_SESSION['tenant_id'] ?? null);
        if (!valid_tenant_slug($slug)) { throw new DomainException('Konteks instansi wajib tersedia.'); }
        return tenant_context($slug);
    }
    return $context;
}
