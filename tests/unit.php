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
foreach (['owner'=>true,'admin'=>true,'operator'=>false,'viewer'=>false] as $role=>$allowed) {
    $_SESSION['user'] = ['role_name'=>$role];
    check(has_permission('devices.create') === $allowed, 'izin perangkat ' . $role);
}
$_SESSION['user'] = ['role_name'=>'operator'];
check(has_permission('members.edit') && !has_permission('members.deactivate') && !has_permission('users.manage'), 'batas operator');
$_SESSION['user'] = ['role_name'=>'viewer'];
check(has_permission('reports.view') && !has_permission('reports.export') && !has_permission('settings.edit'), 'viewer read-only');
foreach (['owner'=>true,'admin'=>true,'operator'=>false,'viewer'=>false] as $role=>$allowed) {
    $_SESSION['user'] = ['role_name'=>$role];
    check(has_permission('cards.replace') === $allowed, 'izin ganti kartu ' . $role);
}
check(str_starts_with(generate_device_id(),'ABS-'), 'kode perangkat baru tanpa merek perangkat keras');
$key = 'test_' . bin2hex(random_bytes(8));
check(rate_limit_hit($key, 2, 60) && rate_limit_hit($key, 2, 60) && !rate_limit_hit($key, 2, 60), 'rate limit');
unlink(__DIR__ . '/../storage/rate_limits/' . hash('sha256', $key) . '.json');
validate_date_filters('2026-01-01', '2026-12-31');
echo "$count pemeriksaan lulus.\n";
