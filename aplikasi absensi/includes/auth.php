<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

function permission_map(): array
{
    $permissions = ['members.view','members.create','members.edit','members.deactivate',
        'cards.view','cards.create','cards.edit','cards.deactivate','devices.view','devices.create',
        'devices.edit','devices.deactivate','attendance.view','reports.view','reports.export',
        'settings.view','settings.edit','users.view','users.manage','logs.view'];
    $map = array_fill_keys($permissions, ['superadmin','admin']);
    $map['groups.view'] = ['superadmin'];
    $map['personal.view'] = ['anggota'];
    return $map;
}

function current_user(): ?array { return is_array($_SESSION['user'] ?? null) ? $_SESSION['user'] : null; }
function current_role(): string { return current_user()['role_name'] ?? ''; }
function has_permission(string $permission): bool {
    if (current_role() === 'superadmin' && !is_superadmin()) { return false; }
    return in_array(current_role(), permission_map()[$permission] ?? [], true);
}
function is_superadmin(): bool { return current_role() === 'superadmin' && ($_SESSION['auth_scope'] ?? '') === 'platform'; }
function home_url(): string { return current_role() === 'anggota' ? 'personal.php' : (is_superadmin() ? 'groups.php' : 'index.php'); }

/** Local roles never confer platform privileges, including forged/legacy role rows. */
function valid_local_identity(array $user): bool
{
    if (!array_key_exists('member_id',$user)) { return false; }
    if (!(int) ($user['is_active'] ?? 0)) { return false; }
    if (($user['role_name'] ?? '') === 'admin') { return empty($user['member_id']); }
    return ($user['role_name'] ?? '') === 'anggota' && (int) ($user['member_id'] ?? 0) > 0;
}

function end_login(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) { session_regenerate_id(true); }
    redirect('login.php?expired=1');
}

/** Refresh the trusted identity before every authorized page; old sessions fail closed. */
function require_login(): void
{
    if (!current_user() || (int) ($_SESSION['auth_version'] ?? 0) !== 3 || time() - (int) ($_SESSION['last_active'] ?? 0) > SESSION_LIFETIME) { end_login(); }
    if (($_SESSION['auth_scope'] ?? '') === 'platform') {
        $stmt = get_control_db()->prepare('SELECT id,name,username,email,is_active,password_hash FROM platform_users WHERE id=?');
        $stmt->execute([current_user()['id']]);
        $fresh = $stmt->fetch();
        if (!$fresh || !(int) $fresh['is_active']) { end_login(); }
        $fresh['role_name'] = 'superadmin';
        $fresh['member_id'] = null;
    } else {
        if (($_SESSION['auth_scope'] ?? '') !== 'group' || !valid_tenant_slug($_SESSION['tenant_id'] ?? null) || (current_user()['tenant_id'] ?? null) !== $_SESSION['tenant_id']) { end_login(); }
        try { tenant_context(); } catch (DomainException $error) { end_login(); }
        $stmt = get_db()->prepare('SELECT u.id,u.name,u.username,u.email,u.is_active,u.password_hash,u.role_id,u.member_id,r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?');
        $stmt->execute([current_user()['id']]);
        $fresh = $stmt->fetch();
        if (!$fresh || !valid_local_identity($fresh)) { end_login(); }
        if ($fresh['role_name'] === 'anggota') {
            $stmt = get_db()->prepare("SELECT id FROM members WHERE id=? AND status='active'");
            $stmt->execute([$fresh['member_id']]);
            if (!$stmt->fetchColumn()) { end_login(); }
        }
        $fresh['tenant_id'] = $_SESSION['tenant_id'];
    }
    if (!hash_equals((string) ($_SESSION['auth_hash'] ?? ''), (string) ($fresh['password_hash'] ?? ''))) { end_login(); }
    unset($fresh['password_hash']);
    $_SESSION['user'] = $fresh;
    $_SESSION['last_active'] = time();
}

function require_permission(string $permission): void
{
    require_login();
    if (!has_permission($permission)) { http_response_code(403); exit('Anda tidak memiliki akses ke halaman ini.'); }
    if (is_superadmin() && !in_array($permission, ['groups.view'], true)) {
        if (!valid_tenant_slug($_SESSION['tenant_id'] ?? null)) { redirect('groups.php'); }
        try { tenant_context(); } catch (DomainException $error) { unset($_SESSION['tenant_id']); redirect('groups.php'); }
    }
    if ($permission !== 'groups.view') { require_group_schema(); }
}

function require_group_schema(): void
{
    static $checked = false;
    if ($checked) { return; }
    try {
        $db = get_db();
        $db->query('SELECT member_id FROM users LIMIT 0');
        if ((int) $db->query("SELECT COUNT(*) FROM roles WHERE name IN ('admin','anggota')")->fetchColumn() !== 2) { throw new RuntimeException('Role belum dimigrasi.'); }
    } catch (Throwable $error) {
        error_log('Skema grup belum siap: '.$error->getMessage());
        http_response_code(503);
        exit('Grup belum siap atau database tidak tersedia. Administrator perlu memeriksa koneksi dan menjalankan migrasi role setelah backup. Lihat panduan MULTI_TENANT.md.');
    }
    $checked = true;
}

/** Never insert a platform user ID into a group's local users FK. */
function local_actor_id(): ?int { return is_superadmin() ? null : (isset(current_user()['id']) ? (int) current_user()['id'] : null); }

function platform_log(string $action, ?string $tenant = null, ?string $description = null): void
{
    $stmt = get_control_db()->prepare('INSERT INTO platform_logs (user_id,action,tenant_slug,description,ip_address) VALUES (?,?,?,?,?)');
    $stmt->execute([current_user()['id'] ?? null, $action, $tenant, $description, client_ip()]);
}

function log_activity(string $action, ?string $entity = null, ?string $entityId = null, ?string $description = null): void
{
    try {
        if (is_superadmin()) {
            platform_log($action, $_SESSION['tenant_id'] ?? null, ($description ?? '') . ' [' . ($entity ?? '') . '#' . ($entityId ?? '') . ']');
            if (empty($_SESSION['tenant_id'])) { return; }
            $description = '[Superadmin #' . current_user()['id'] . '] ' . ($description ?? '');
        }
        $stmt = get_db()->prepare('INSERT INTO activity_logs (user_id,action,entity,entity_id,description,ip_address,user_agent) VALUES (?,?,?,?,?,?,?)');
        $stmt->execute([local_actor_id(),$action,$entity,$entityId,$description,client_ip(),substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),0,512)]);
    } catch (Throwable $error) { error_log('Audit gagal: ' . $error->getMessage()); }
}
