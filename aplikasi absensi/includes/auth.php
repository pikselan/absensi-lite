<?php
/**
 * Absensi Lite — Autentikasi session & Role-Based Access Control (RBAC)
 *
 * Role: owner, admin, operator, viewer
 * Setiap halaman wajib memanggil require_login() dan
 * require_permission('<izin>') sebelum menampilkan/menyimpan data.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

/** Matriks izin per role. */
function permission_map(): array
{
    return [
        'members.view'       => ['owner', 'admin', 'operator', 'viewer'],
        'members.create'     => ['owner', 'admin', 'operator'],
        'members.edit'       => ['owner', 'admin', 'operator'],
        'members.deactivate' => ['owner', 'admin'],
        'cards.view'         => ['owner', 'admin', 'operator', 'viewer'],
        'cards.create'       => ['owner', 'admin', 'operator'],
        'cards.edit'         => ['owner', 'admin', 'operator'],
        'cards.deactivate'   => ['owner', 'admin'],
        'devices.view'       => ['owner', 'admin', 'operator', 'viewer'],
        'devices.create'     => ['owner', 'admin'],
        'devices.edit'       => ['owner', 'admin'],
        'devices.deactivate' => ['owner', 'admin'],
        'attendance.view'    => ['owner', 'admin', 'operator', 'viewer'],
        'reports.view'       => ['owner', 'admin', 'operator', 'viewer'],
        'reports.export'     => ['owner', 'admin', 'operator'],
        'settings.view'      => ['owner', 'admin'],
        'settings.edit'      => ['owner', 'admin'],
        'users.view'         => ['owner'],
        'users.manage'       => ['owner'],
        'logs.view'          => ['owner', 'admin'],
    ];
}

/** User yang sedang login (dari session), atau null. */
function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

function current_role(): string
{
    $user = current_user();
    return $user['role_name'] ?? '';
}

function has_permission(string $permission): bool
{
    $map = permission_map();
    if (!isset($map[$permission])) {
        return false;
    }
    return in_array(current_role(), $map[$permission], true);
}

/** Wajib login; jika belum, arahkan ke halaman login. */
function require_login(): void
{
    if (current_user() === null || !valid_tenant_slug($_SESSION['tenant_id'] ?? null) || (current_user()['tenant_id'] ?? null) !== ($_SESSION['tenant_id'] ?? null)) {
        unset($_SESSION['user'], $_SESSION['tenant_id']);
        redirect('login.php');
    }
    try { tenant_context(); }
    catch (DomainException $error) {
        session_unset(); session_destroy(); redirect('login.php');
    }
    // Baca ulang role/status setiap request; perubahan hak akses berlaku segera.
    $stmt = get_db()->prepare('SELECT u.id, u.name, u.username, u.email, u.role_id, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_active=1');
    $stmt->execute([current_user()['id']]);
    $fresh = $stmt->fetch();
    if (!$fresh) { session_unset(); session_destroy(); redirect('login.php'); }
    $fresh['tenant_id'] = tenant_context()['slug'];
    $_SESSION['user'] = $fresh;
    // Timeout idle: keluar otomatis jika tidak aktif terlalu lama.
    $lastActive = (int) ($_SESSION['last_active'] ?? time());
    if (time() - $lastActive > SESSION_LIFETIME) {
        session_unset();
        session_destroy();
        redirect('login.php?expired=1');
    }
    $_SESSION['last_active'] = time();
}

/** Wajib memiliki izin tertentu; jika tidak, tampilkan 403. */
function require_permission(string $permission): void
{
    require_login();
    if (!has_permission($permission)) {
        http_response_code(403);
        exit('Anda tidak memiliki akses ke halaman ini.');
    }
}

/** Catat aktivitas penting ke tabel activity_logs (audit log). */
function log_activity(string $action, ?string $entity = null, ?string $entityId = null, ?string $description = null): void
{
    try {
        $user = current_user();
        $stmt = get_db()->prepare(
            'INSERT INTO activity_logs (user_id, action, entity, entity_id, description, ip_address, user_agent)
             VALUES (:user_id, :action, :entity, :entity_id, :description, :ip, :ua)'
        );
        $stmt->execute([
            ':user_id' => $user['id'] ?? null,
            ':action' => $action,
            ':entity' => $entity,
            ':entity_id' => $entityId,
            ':description' => $description,
            ':ip' => client_ip(),
            ':ua' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512),
        ]);
    } catch (Throwable $e) {
        // Audit log tidak boleh menggagalkan proses utama.
        error_log('Gagal menulis activity log: ' . $e->getMessage());
    }
}
