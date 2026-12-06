<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/rate_limiter.php';
require_once __DIR__ . '/../includes/validation.php';

$_SESSION = [];
$count = 0;
function check(bool $ok, string $name): void {
    global $count;
    if (!$ok) { throw new RuntimeException('FAIL: ' . $name); }
    ++$count;
    echo 'PASS: ' . $name . PHP_EOL;
}
check(normalize_uid('a1:b2-c3 d4') === 'A1B2C3D4', 'normalisasi UID');
check(is_valid_uid('A1B2C3D4') && !is_valid_uid('XX!'), 'validasi UID');
check(e('<script>') === '&lt;script&gt;', 'escape HTML');
check(device_status(null) === 'offline', 'belum komunikasi offline');
check(device_status(date('Y-m-d H:i:s', time()-181)) === 'offline', 'offline >180 detik');
check(device_status(date('Y-m-d H:i:s')) === 'online', 'perangkat online');
$token = generate_device_token();
check(strlen($token) === 64 && password_verify($token, password_hash($token, PASSWORD_DEFAULT)), 'hash token');
check($token !== generate_device_token(), 'token acak');
check((bool) preg_match('/^[a-f0-9-]{36}$/', generate_transaction_id()), 'UUID transaksi');
$csrf = csrf_token();
$_POST['csrf_token'] = $csrf;
check(csrf_validate(), 'CSRF valid');
$_POST['csrf_token'] = 'salah';
check(!csrf_validate(), 'CSRF salah ditolak');
check(csv_safe('=1+1') === "'=1+1" && csv_safe('Budi') === 'Budi', 'CSV formula injection');
foreach (['superadmin'=>true,'admin'=>true,'anggota'=>false,'owner'=>false,'operator'=>false,'viewer'=>false] as $role=>$allowed) {
    $_SESSION['auth_scope'] = $role === 'superadmin' ? 'platform' : 'group';
    $_SESSION['user'] = ['id'=>1,'role_name'=>$role];
    check(has_permission('devices.create') === $allowed, 'izin perangkat ' . $role);
}
$_SESSION['auth_scope'] = 'platform'; $_SESSION['user'] = ['id'=>1,'role_name'=>'superadmin'];
check(has_permission('groups.view') && has_permission('users.manage') && local_actor_id() === null, 'superadmin global dan FK actor null');
$_SESSION['auth_scope'] = 'group';
check(!has_permission('groups.view') && !has_permission('users.manage'), 'role superadmin lokal ditolak');
$_SESSION['user'] = ['id'=>1,'role_name'=>'admin'];
check(has_permission('users.manage') && !has_permission('groups.view') && !has_permission('personal.view'), 'admin hanya grup');
$_SESSION['user'] = ['id'=>2,'role_name'=>'anggota','member_id'=>7];
check(has_permission('personal.view'), 'anggota akses pribadi');
foreach (array_keys(permission_map()) as $permission) {
    if ($permission !== 'personal.view') { check(!has_permission($permission), 'anggota dilarang ' . $permission); }
}
check(valid_local_identity(['is_active'=>1,'role_name'=>'anggota','member_id'=>7]), 'anggota tertaut valid');
check(!valid_local_identity(['is_active'=>1,'role_name'=>'anggota','member_id'=>null]), 'anggota tanpa tautan ditolak');
check(!valid_local_identity(['is_active'=>1,'role_name'=>'superadmin','member_id'=>null]), 'superadmin dari DB grup ditolak');
check(!valid_local_identity(['is_active'=>1,'role_name'=>'owner','member_id'=>null]), 'legacy wajib migrasi');
check(!valid_local_identity(['is_active'=>0,'role_name'=>'admin','member_id'=>null]), 'admin nonaktif ditolak');
check(valid_local_identity(['is_active'=>1,'role_name'=>'admin','member_id'=>null]), 'admin tanpa tautan valid');
check(!valid_local_identity(['is_active'=>1,'role_name'=>'admin']), 'skema tanpa member_id wajib migrasi');
$key = 'test_' . bin2hex(random_bytes(8));
check(rate_limit_hit($key, 2, 60) && rate_limit_hit($key, 2, 60) && !rate_limit_hit($key, 2, 60), 'rate limit');
unlink(__DIR__ . '/../storage/rate_limits/' . hash('sha256', $key) . '.json');
validate_date_filters('2026-01-01', '2026-12-31');
echo "$count pemeriksaan lulus.\n";
