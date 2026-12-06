<?php
/** Runs the real card lifecycle service with SQLite. MySQL locking still needs target testing. */
declare(strict_types=1);
require_once __DIR__.'/../src/MemberCards.php';
require_once __DIR__.'/../src/CardHistoryMigration.php';
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/csrf.php';
$count = 0;
function expect(bool $ok,string $label): void {
    global $count;
    if (!$ok) { throw new RuntimeException('FAIL: '.$label); }
    ++$count; echo 'PASS: '.$label.PHP_EOL;
}
function denied(callable $work,string $label): void {
    try { $work(); } catch (Throwable $error) { expect(true,$label); return; }
    expect(false,$label);
}
$db = new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('PRAGMA foreign_keys=ON');
$db->exec('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT)'); $db->exec("INSERT INTO users VALUES (1,'Petugas Uji')");
$db->exec('CREATE TABLE attendance_settings(id INTEGER PRIMARY KEY)'); $db->exec('INSERT INTO attendance_settings VALUES (1)');
$db->exec('CREATE TABLE members(id INTEGER PRIMARY KEY,member_code TEXT UNIQUE,full_name TEXT,email TEXT,phone TEXT,department TEXT,position TEXT,notes TEXT,status TEXT,created_by INTEGER REFERENCES users(id))');
$db->exec('CREATE TABLE rfid_cards(id INTEGER PRIMARY KEY,member_id INTEGER NOT NULL REFERENCES members(id),uid TEXT NOT NULL UNIQUE,label TEXT,is_active INTEGER NOT NULL,registered_by INTEGER REFERENCES users(id),created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$db->exec('CREATE TABLE card_history(id INTEGER PRIMARY KEY,member_id INTEGER NOT NULL REFERENCES members(id),action TEXT,old_card_id INTEGER REFERENCES rfid_cards(id),new_card_id INTEGER REFERENCES rfid_cards(id),old_uid TEXT,new_uid TEXT,reason TEXT,user_id INTEGER REFERENCES users(id),baseline_card_id INTEGER UNIQUE REFERENCES rfid_cards(id),created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$db->exec('CREATE TABLE activity_logs(id INTEGER PRIMARY KEY,user_id INTEGER REFERENCES users(id),action TEXT,entity TEXT,entity_id TEXT,description TEXT,ip_address TEXT)');
$db->exec('CREATE TABLE attendance_records(id INTEGER PRIMARY KEY,member_id INTEGER REFERENCES members(id),card_id INTEGER REFERENCES rfid_cards(id),uid TEXT,server_time TEXT)');
$manager = new MemberCards($db);
$data = ['member_code'=>'AGT-1','full_name'=>'Anggota A','email'=>'a@example.test','phone'=>'','department'=>'','position'=>'','notes'=>''];
$member = $manager->createMember($data,'a1:b2-c3 d4',1);
$old = (int) $db->query("SELECT id FROM rfid_cards WHERE uid='A1B2C3D4'")->fetchColumn();
expect($member>0 && $old>0,'anggota dan kartu pertama dibuat bersama');
expect((int) $db->query('SELECT COUNT(*) FROM card_history')->fetchColumn()===1,'pendaftaran tercatat');
expect((int) $db->query('SELECT user_id FROM card_history')->fetchColumn()===1,'petugas tercatat');
expect($db->query('SELECT created_at FROM card_history')->fetchColumn()!==false,'waktu tercatat');
denied(fn()=>$manager->createMember(array_merge($data,['member_code'=>'AGT-2']),'',1),'anggota tanpa kartu ditolak');
denied(fn()=>$manager->createMember(array_merge($data,['member_code'=>'AGT-2']),'A1B2C3D4',1),'kartu duplikat ditolak');
expect((int) $db->query('SELECT COUNT(*) FROM members')->fetchColumn()===1,'gagal kartu tidak menyisakan anggota');
denied(fn()=>$manager->createMember($data,'11112222',1),'kode anggota duplikat ditolak');
expect((int) $db->query('SELECT COUNT(*) FROM rfid_cards')->fetchColumn()===1,'gagal anggota tidak menyisakan kartu');
denied(fn()=>$manager->add(999,'12345678','Kartu baru',1),'anggota tidak ada ditolak');
denied(fn()=>$manager->add($member,'ZXXX','Kartu baru',1),'nomor tidak valid ditolak');
denied(fn()=>$manager->add($member,'12345678','',1),'alasan kosong ditolak');
$secondMember = $manager->createMember(array_merge($data,['member_code'=>'AGT-2','full_name'=>'Anggota B']),'BBBBBBBB',1);
denied(fn()=>$manager->replace($secondMember,$old,'CCCCCCCC','Hilang',1),'kartu bukan milik anggota ditolak');
$db->prepare("INSERT INTO attendance_records(member_id,card_id,uid,server_time) VALUES (?,?,?,'2026-12-06 08:00:00')")->execute([$member,$old,'A1B2C3D4']);
$beforeAttendance = $db->query('SELECT * FROM attendance_records')->fetchAll();
$new = $manager->replace($member,$old,'11112222','Kartu lama hilang',1);
expect((int) $db->query('SELECT is_active FROM rfid_cards WHERE id='.$old)->fetchColumn()===0,'kartu hilang dinonaktifkan');
expect((int) $db->query('SELECT is_active FROM rfid_cards WHERE id='.$new)->fetchColumn()===1,'kartu pengganti aktif');
expect($db->query('SELECT uid FROM rfid_cards WHERE id='.$old)->fetchColumn()==='A1B2C3D4','nomor kartu lama tidak ditimpa');
expect((int) $db->query('SELECT member_id FROM rfid_cards WHERE id='.$old)->fetchColumn()===$member,'pemilik kartu lama tidak ditimpa');
expect($beforeAttendance===$db->query('SELECT * FROM attendance_records')->fetchAll(),'absensi lama tidak berubah');
$change = $db->query("SELECT * FROM card_history WHERE action='replaced'")->fetch();
expect($change['old_uid']==='A1B2C3D4' && $change['new_uid']==='11112222' && $change['reason']==='Kartu lama hilang','nomor lama/baru dan alasan tersimpan');
expect((int) $change['member_id']===$member && (int) $change['user_id']===1,'riwayat terikat anggota dan petugas');
denied(fn()=>$manager->replace($member,$old,'33334444','Ulang request',1),'penggantian kartu lama berulang ditolak');
denied(fn()=>$manager->setActive($member,$old,true,'Ditemukan lagi',1),'kartu yang diganti tidak dapat diaktifkan ulang');
$before = (int) $db->query('SELECT COUNT(*) FROM card_history')->fetchColumn();
denied(fn()=>$manager->replace($member,$new,'BBBBBBBB','Kartu sudah milik B',1),'kartu pengganti milik orang lain ditolak');
expect((int) $db->query('SELECT is_active FROM rfid_cards WHERE id='.$new)->fetchColumn()===1,'penggantian gagal tidak mematikan kartu aktif');
expect((int) $db->query('SELECT COUNT(*) FROM card_history')->fetchColumn()===$before,'kegagalan tidak menghasilkan riwayat palsu');
$manager->setActive($member,$new,false,'Diblokir sementara',1);
expect((int) $db->query('SELECT is_active FROM rfid_cards WHERE id='.$new)->fetchColumn()===0,'nonaktif sementara berhasil');
$manager->setActive($member,$new,true,'Diblokir selesai',1);
expect((int) $db->query('SELECT is_active FROM rfid_cards WHERE id='.$new)->fetchColumn()===1,'aktifkan kembali kartu bukan pengganti yang hilang');
denied(fn()=>$manager->setActive($member,$new,true,'Tidak berubah',1),'status sama tidak menggandakan riwayat');
$extra = $manager->add($member,'55556666','Kartu tambahan',1);
expect($extra>$new,'beberapa kartu per anggota tetap didukung');
$manager->setActive($member,$extra,false,'Dilaporkan hilang',1);
$replacementInactive = $manager->replace($member,$extra,'DDDDEEEE','Penggantian setelah laporan hilang',1);
expect($replacementInactive>0 && (int) $db->query('SELECT is_active FROM rfid_cards WHERE id='.$extra)->fetchColumn()===0,'kartu yang diblokir lebih dahulu tetap dapat diganti');
$db->exec("UPDATE members SET status='inactive' WHERE id=$member");
denied(fn()=>$manager->add($member,'77778888','Baru',1),'anggota nonaktif tidak mendapat kartu aktif baru');
denied(fn()=>$manager->replace($member,$new,'77778888','Baru',1),'anggota nonaktif tidak dapat mengganti kartu');
$db->exec("UPDATE members SET status='active' WHERE id=$member");
// A failed mandatory audit must roll back card state AND lifecycle history.
$db->exec("CREATE TRIGGER fail_audit BEFORE INSERT ON activity_logs BEGIN SELECT RAISE(ABORT,'forced audit failure'); END");
$before = (int) $db->query('SELECT COUNT(*) FROM card_history')->fetchColumn();
denied(fn()=>$manager->replace($member,$new,'99990000','Audit gagal',1),'audit gagal membatalkan transaksi');
expect((int) $db->query('SELECT is_active FROM rfid_cards WHERE id='.$new)->fetchColumn()===1,'audit gagal memulihkan status lama');
expect((int) $db->query("SELECT COUNT(*) FROM rfid_cards WHERE uid='99990000'")->fetchColumn()===0,'audit gagal menghapus insert kartu baru melalui rollback');
expect((int) $db->query('SELECT COUNT(*) FROM card_history')->fetchColumn()===$before,'audit gagal rollback riwayat');
$db->exec('DROP TRIGGER fail_audit');
// Legacy fixture: no synthetic card for a legacy member without a card.
$db->exec("INSERT INTO members(member_code,full_name,status) VALUES ('LEGACY-NO-CARD','Belum berkartu','active')");
$db->prepare("INSERT INTO rfid_cards(member_id,uid,is_active) VALUES (?,'ABCDEF12',0)")->execute([$member]);
$beforeCards = $db->query('SELECT * FROM rfid_cards ORDER BY id')->fetchAll();
expect(baseline_card_history($db)===1,'migrasi hanya mencatat kartu lama yang belum memiliki riwayat');
expect(baseline_card_history($db)===0,'migrasi ulang tidak menggandakan catatan');
expect($beforeCards===$db->query('SELECT * FROM rfid_cards ORDER BY id')->fetchAll(),'migrasi tidak mengubah kartu atau status lama');
$baseline = $db->query("SELECT * FROM card_history WHERE action='baseline'")->fetch();
expect($baseline['user_id']===null && str_contains($baseline['reason'],'bukan waktu pendaftaran'),'baseline tidak mengarang petugas/waktu masa lalu');
expect($beforeAttendance===$db->query('SELECT * FROM attendance_records')->fetchAll(),'migrasi tidak mengubah absensi');
// Missing migration must fail closed without orphaning a new member/card.
$db->exec('ALTER TABLE card_history RENAME TO card_history_saved');
denied(fn()=>$manager->createMember(array_merge($data,['member_code'=>'NO-HISTORY']),'ABCD1234',1),'tanpa tabel riwayat pendaftaran dibatalkan');
expect((int) $db->query("SELECT COUNT(*) FROM members WHERE member_code='NO-HISTORY'")->fetchColumn()===0,'tanpa riwayat tidak ada anggota yatim');
expect((int) $db->query("SELECT COUNT(*) FROM rfid_cards WHERE uid='ABCD1234'")->fetchColumn()===0,'tanpa riwayat tidak ada kartu yatim');
$db->exec('ALTER TABLE card_history_saved RENAME TO card_history');
$manager->add($member,'88889999','<img src=x onerror=alert(1)>',1);
// Render the actual panel against these fixtures to verify role-specific forms and escaping.
$selectedMember = $db->query('SELECT * FROM members WHERE id='.$member)->fetch();
$selectedMember['full_name'] = '<script>alert(1)</script>';
$historyReady = true;
$_GET = [];
foreach (['owner','operator','viewer'] as $role) {
    $_SESSION['user'] = ['id'=>1,'role_name'=>$role];
    ob_start(); require __DIR__.'/../includes/member_cards_panel.php'; $html = ob_get_clean();
    expect(!str_contains($html,'<script>alert(1)</script>') && str_contains($html,'&lt;script&gt;'),'nama anggota di-escape untuk '.$role);
    expect(str_contains($html,'name="action" value="card_replace"')===($role==='owner'),'form ganti kartu sesuai izin '.$role);
    expect(str_contains($html,'name="action" value="card_add"')===($role!=='viewer'),'form tambah kartu sesuai izin '.$role);
    expect(str_contains($html,'Riwayat Kartu Anggota'),'riwayat terlihat untuk '.$role);
    expect(!str_contains($html,'<img src=x onerror=alert(1)>') && str_contains($html,'&lt;img src=x onerror=alert(1)&gt;'),'alasan riwayat di-escape untuk '.$role);
}
echo "$count pemeriksaan siklus kartu lulus.\n";
