<?php
/** Jalankan HANYA dengan database uji baru/kosong bernama absensi_test_*. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/config.php';
if (!str_starts_with(env('DB_NAME'), 'absensi_test_')) { throw new RuntimeException('DB_NAME wajib absensi_test_*'); }
$db = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', env('DB_HOST','127.0.0.1'), env('DB_PORT','3306'), env('DB_NAME')), env('DB_USER'), env('DB_PASS'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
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
require_once __DIR__.'/../src/MemberCards.php';
require_once __DIR__.'/../src/CardHistoryMigration.php';
$cards = new MemberCards($db);
$data = ['member_code'=>'TEST-CARDS','full_name'=>'Uji Penggantian','email'=>'','phone'=>'','department'=>'','position'=>'','notes'=>''];
$newMember = $cards->createMember($data,'ABCDEF99',null);
$oldCard = (int) $db->query("SELECT id FROM rfid_cards WHERE uid='ABCDEF99'")->fetchColumn();
$db->exec("UPDATE attendance_settings SET check_in_start='00:00:00',check_in_end='23:59:59',check_out_start='23:59:59',check_out_end='23:59:59',duplicate_window_seconds=0");
$scan = $engine->processScan($device,'ABCDEF99','card-flow-001');
verify($scan['status']==='success','kartu pertama bisa digunakan');
$historyAttendance = $db->query('SELECT * FROM attendance_records WHERE member_id='.$newMember)->fetchAll();
$newCard = $cards->replace($newMember,$oldCard,'ABCDEFAA','Kartu hilang',null);
verify($engine->processScan($device,'ABCDEF99','card-flow-002')['status']==='inactive_card','scan kartu hilang ditolak setelah penggantian');
verify($engine->processScan($device,'ABCDEFAA','card-flow-003')['status']==='already_checked_in','kartu pengganti dikenali dan aturan harian tetap berlaku');
$stmt = $db->prepare('SELECT * FROM attendance_records WHERE id=?'); $stmt->execute([$historyAttendance[0]['id']]);
verify($stmt->fetch()===$historyAttendance[0],'record absensi lama tidak ditimpa saat ganti kartu');
verify((int) $db->query("SELECT COUNT(*) FROM card_history WHERE member_id=$newMember AND action='replaced'")->fetchColumn()===1,'riwayat penggantian tersimpan satu kali');
$historyCount = (int) $db->query('SELECT COUNT(*) FROM card_history')->fetchColumn();
baseline_card_history($db); $afterBaseline = (int) $db->query('SELECT COUNT(*) FROM card_history')->fetchColumn();
verify(baseline_card_history($db)===0 && (int) $db->query('SELECT COUNT(*) FROM card_history')->fetchColumn()===$afterBaseline,'migrasi baseline idempoten');
echo "$count pemeriksaan integrasi lulus. Database uji dipertahankan untuk inspeksi.\n";
