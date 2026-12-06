<?php
/** SQLite test of actual personal-data SQL; not a replacement for MySQL integration. */
declare(strict_types=1);
require_once __DIR__.'/../src/PersonalData.php';
$count = 0;
function verify(bool $ok,string $label): void {
    global $count;
    if (!$ok) { throw new RuntimeException('FAIL: '.$label); }
    ++$count; echo 'PASS: '.$label.PHP_EOL;
}
function fixture(string $prefix): PDO {
    $db = new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE members(id INTEGER PRIMARY KEY,member_code TEXT,full_name TEXT,email TEXT,phone TEXT,department TEXT,position TEXT,status TEXT)');
    $db->exec('CREATE TABLE rfid_cards(id INTEGER PRIMARY KEY,member_id INTEGER,uid TEXT,label TEXT,is_active INTEGER)');
    $db->exec('CREATE TABLE attendance_records(id INTEGER PRIMARY KEY,member_id INTEGER,server_time TEXT,attendance_type TEXT,status TEXT,is_late INTEGER)');
    $member = $db->prepare("INSERT INTO members VALUES (?, ?, ?, 'email@example.test', '', '', '', 'active')");
    $card = $db->prepare("INSERT INTO rfid_cards VALUES (?,?,?,'Kartu',1)");
    $record = $db->prepare("INSERT INTO attendance_records VALUES (?,?,'2026-12-06 08:00:00','check_in','success',0)");
    foreach ([1,2] as $id) {
        $member->execute([$id,'CODE-'.$id,$prefix.' Person '.$id]);
        $card->execute([$id,$id,$prefix.'UID'.$id]);
        $record->execute([$id,$id]);
    }
    return $db;
}
$a = fixture('A'); $b = fixture('B');
$user = ['role_name'=>'anggota','member_id'=>1];
$_GET = ['member_id'=>2,'id'=>2,'tenant_id'=>'kantor-b','export'=>'csv'];
$_POST = $_GET;
verify(personal_member_id($user)===1,'ID dari session, bukan GET/POST');
verify(personal_profile($a,$user)['full_name']==='A Person 1','profil hanya diri sendiri');
verify(personal_profile($b,$user)['full_name']==='B Person 1','ID sama independen antar DB');
$cards = personal_cards($a,$user);
verify(count($cards)===1 && $cards[0]['uid']==='AUID1','kartu orang lain tidak terlihat');
$records = personal_records($a,$user,'2026-12-01','2027-01-01',15,0);
verify($records['total']===1 && count($records['records'])===1,'riwayat dan hitungan hanya diri sendiri');
verify(personal_records($a,$user,'2027-01-01','2027-02-01',15,0)['total']===0,'filter tanggal');
verify(count(personal_records($a,$user,'2026-12-01','2027-01-01',15,15)['records'])===0,'pagination');
foreach ([['role_name'=>'admin','member_id'=>1],['role_name'=>'anggota'],['role_name'=>'superadmin','member_id'=>1]] as $bad) {
    try { personal_profile($a,$bad); verify(false,'identitas salah ditolak'); }
    catch (DomainException $error) { verify(true,'identitas salah ditolak'); }
}
echo "$count pemeriksaan data pribadi lulus.\n";
