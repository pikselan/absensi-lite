<?php
/** Jalankan HANYA dengan database uji baru/kosong bernama absensi_test_*. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/tenancy.php';
$tenant = tenant_context();
if (!str_starts_with($tenant['db_name'], 'absensi_test_')) { throw new RuntimeException('DB_NAME wajib absensi_test_*'); }
$db = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $tenant['db_host'], $tenant['db_port'], $tenant['db_name']), $tenant['db_user'], $tenant['db_pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ($db->query('SHOW TABLES')->fetchColumn() !== false) { throw new RuntimeException('Database uji wajib kosong; tidak ada data dihapus.'); }
$sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__.'/../database/schema.sql'));
foreach (explode(';', $sql) as $statement) { if (trim($statement) !== '') { $db->exec($statement); } }
require_once __DIR__ . '/../src/AttendanceEngine.php';
$db = get_db();
$db->exec("INSERT INTO members(member_code,full_name) VALUES ('TEST-1','Anggota Uji')");
$member = (int) $db->lastInsertId();
$stmt = $db->prepare('INSERT INTO devices(device_id,name,token_hash) VALUES (?,?,?)');
$stmt->execute(['ESP32-TEST','Uji',password_hash('test-only-token', PASSWORD_DEFAULT)]);
$device = $db->query("SELECT * FROM devices WHERE device_id='ESP32-TEST'")->fetch();
$stmt = $db->prepare("INSERT INTO rfid_cards(member_id,uid) VALUES (?, 'A1B2C3D4')");
$stmt->execute([$member]);
$db->exec("UPDATE attendance_settings SET allow_outside_window=1, duplicate_window_seconds=0, check_in_start='00:00:00',check_in_end='23:59:59',check_out_start='23:59:59',check_out_end='23:59:59'");
$engine = new AttendanceEngine();
$count = 0;
function verify(bool $ok, string $label): void {
    global $count;
    if (!$ok) { throw new RuntimeException('FAIL: '.$label); }
    ++$count; echo 'PASS: '.$label.PHP_EOL;
}
$first = $engine->processScan($device, 'A1B2C3D4', 'test-transaction-001');
verify($first['status']==='success' && $first['data']['attendance_type']==='check_in', 'check-in');
$retry = $engine->processScan($device, 'A1B2C3D4', 'test-transaction-001');
verify($retry['status']==='success' && $retry['replayed'] && $retry['data']['record_id']===$first['data']['record_id'], 'retry idempoten');
$conflict = $engine->processScan($device, 'FFFFFFFF', 'test-transaction-001');
verify($conflict['status']==='transaction_conflict' && !isset($conflict['data']), 'konflik payload tanpa bocor data');
verify($engine->processScan($device, 'A1B2C3D4', 'test-transaction-002')['status']==='already_checked_in', 'satu check-in per hari');
$db->exec('UPDATE attendance_settings SET duplicate_window_seconds=3600');
verify($engine->processScan($device, 'A1B2C3D4', 'test-transaction-003')['status']==='duplicate', 'jendela duplikat');
verify($engine->processScan($device, 'FFFFFFFF', 'test-transaction-004')['status']==='unknown_card', 'kartu asing');
$db->exec('UPDATE rfid_cards SET is_active=0');
verify($engine->processScan($device, 'A1B2C3D4', 'test-transaction-005')['status']==='inactive_card', 'kartu nonaktif');
$db->exec('UPDATE rfid_cards SET is_active=1');
$db->exec("UPDATE members SET status='inactive'");
verify($engine->processScan($device, 'A1B2C3D4', 'test-transaction-006')['status']==='inactive_member', 'anggota nonaktif');
$db->exec("UPDATE members SET status='active'");
$db->exec("UPDATE attendance_settings SET duplicate_window_seconds=0,check_in_start='00:00:00',check_in_end='00:00:00',check_out_start='00:00:00',check_out_end='23:59:59'");
verify($engine->processScan($device, 'A1B2C3D4', 'test-transaction-007')['data']['attendance_type']==='check_out', 'check-out');
verify($engine->processScan($device, 'A1B2C3D4', 'test-transaction-008')['status']==='already_checked_out', 'satu check-out per hari');
verify($engine->processScan($device, 'invalid!', 'test-transaction-009')['status']==='invalid', 'UID tidak valid');
verify((int) $db->query("SELECT COUNT(*) FROM attendance_records WHERE transaction_id='test-transaction-001'")->fetchColumn()===1, 'unique transaction');
// Migration tests deliberately add legacy accounts without deleting any fixtures.
require_once __DIR__.'/../src/RoleMigration.php';
require_once __DIR__.'/../src/PersonalData.php';
$db->exec("INSERT INTO roles(name) VALUES ('owner'),('operator'),('viewer'),('superadmin')");
foreach (['owner','operator','viewer','superadmin'] as $legacy) {
    $stmt = $db->prepare("INSERT INTO users(role_id,name,username,email,password_hash) VALUES ((SELECT id FROM roles WHERE name=?),?,?,?,?)");
    $stmt->execute([$legacy,$legacy,$legacy,$legacy.'@example.test',password_hash('test-password',PASSWORD_DEFAULT)]);
}
$before = (int) $db->query('SELECT COUNT(*) FROM attendance_records')->fetchColumn();
$migration = migrate_group_roles($db);
verify($migration['admins']===1 && $migration['disabled_legacy']===3,'migrasi role legacy aman');
verify((int) $db->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE u.username='owner' AND r.name='admin' AND u.is_active=1")->fetchColumn()===1,'owner menjadi admin grup bukan superadmin');
verify((int) $db->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE u.username IN ('operator','viewer','superadmin') AND r.name='anggota' AND u.is_active=0 AND u.member_id IS NULL")->fetchColumn()===3,'role legacy lain dinonaktifkan tanpa tebakan tautan');
verify((int) $db->query('SELECT COUNT(*) FROM attendance_records')->fetchColumn()===$before,'histori tidak berubah oleh migrasi');
verify(migrate_group_roles($db)['already_applied']===true,'migrasi idempoten');
$stmt = $db->prepare("UPDATE users SET member_id=?,is_active=1 WHERE username='operator'"); $stmt->execute([$member]);
verify(personal_profile($db,['role_name'=>'anggota','member_id'=>$member])['member_code']==='TEST-1','akun tertaut melihat profil sendiri');
try {
    $stmt = $db->prepare("UPDATE users SET member_id=? WHERE username='viewer'"); $stmt->execute([$member]);
    verify(false,'satu identitas anggota satu akun');
} catch (PDOException $error) { verify(true,'satu identitas anggota satu akun'); }
echo "$count pemeriksaan integrasi lulus. Database uji dipertahankan untuk inspeksi.\n";
