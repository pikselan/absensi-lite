<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/helpers.php';

/** A card's physical number and owner are immutable. Replacements create a new row. */
final class MemberCards
{
    private PDO $db;
    public function __construct(PDO $db) { $this->db = $db; }
    private function lockSuffix(): string { return $this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : ''; }
    private function transaction(callable $work)
    {
        $this->db->beginTransaction();
        try {
            // Same first lock as AttendanceEngine: scans and replacements cannot interleave.
            $row = $this->db->query('SELECT id FROM attendance_settings WHERE id=1'.$this->lockSuffix())->fetch();
            if (!$row) { throw new RuntimeException('Pengaturan aplikasi tidak tersedia.'); }
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            throw $error;
        }
    }
    private function uid(string $value): string
    {
        if (strlen($value)>64) { throw new DomainException('Nomor kartu terlalu panjang.'); }
        $value = normalize_uid($value);
        if (!is_valid_uid($value)) { throw new DomainException('Nomor kartu tidak valid. Salin nomor yang tertera dari pembaca kartu, misalnya A1B2C3D4.'); }
        return $value;
    }
    private function reason(string $value): string
    {
        $value = trim($value);
        if ($value==='' || strlen($value)>500) { throw new DomainException('Alasan wajib diisi, maksimal 500 karakter.'); }
        return $value;
    }
    private function member(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM members WHERE id=?'.$this->lockSuffix());
        $stmt->execute([$id]); $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new DomainException('Anggota tidak ditemukan.'); }
        return $row;
    }
    private function card(int $memberId,int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM rfid_cards WHERE id=? AND member_id=?'.$this->lockSuffix());
        $stmt->execute([$id,$memberId]); $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new DomainException('Kartu bukan milik anggota yang dipilih.'); }
        return $row;
    }
    private function insertCard(int $memberId,string $uid,?int $actor): int
    {
        $stmt = $this->db->prepare('SELECT id FROM rfid_cards WHERE uid=?'); $stmt->execute([$uid]);
        if ($stmt->fetchColumn()) { throw new DomainException('Nomor kartu sudah pernah terdaftar. Gunakan kartu baru agar riwayat kepemilikan tetap terjaga.'); }
        $this->db->prepare('INSERT INTO rfid_cards(member_id,uid,is_active,registered_by) VALUES (?,?,1,?)')->execute([$memberId,$uid,$actor]);
        return (int) $this->db->lastInsertId();
    }
    private function history(int $member,string $action,?array $old,?array $new,string $reason,?int $actor): void
    {
        $this->db->prepare('INSERT INTO card_history(member_id,action,old_card_id,new_card_id,old_uid,new_uid,reason,user_id) VALUES (?,?,?,?,?,?,?,?)')->execute([$member,$action,$old['id'] ?? null,$new['id'] ?? null,$old['uid'] ?? null,$new['uid'] ?? null,$reason,$actor]);
        // Important audit is in the SAME transaction; a failed history/audit write rolls back all changes.
        $this->db->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,description,ip_address) VALUES (?,?,?,?,?,?)')->execute([$actor,'card.'.$action,'member',(string) $member,$reason.' | '.($old['uid'] ?? '—').' → '.($new['uid'] ?? '—'),client_ip()]);
    }
    public function createMember(array $data,string $rawUid,?int $actor): int
    {
        $uid = $this->uid($rawUid);
        $limits = ['member_code'=>50,'full_name'=>150,'email'=>150,'phone'=>30,'department'=>100,'position'=>100,'notes'=>10000];
        foreach ($limits as $field=>$max) {
            if (!is_string($data[$field] ?? null) || strlen($data[$field])>$max) { throw new DomainException('Data anggota tidak valid.'); }
        }
        if (trim($data['member_code'])==='' || trim($data['full_name'])==='' || ($data['email']!=='' && !filter_var($data['email'],FILTER_VALIDATE_EMAIL))) { throw new DomainException('Kode, nama, dan email anggota tidak valid.'); }
        return $this->transaction(function () use ($data,$uid,$actor): int {
            $this->db->prepare('INSERT INTO members(member_code,full_name,email,phone,department,position,notes,status,created_by) VALUES (?,?,?,?,?,?,?,\'active\',?)')->execute([$data['member_code'],$data['full_name'],$data['email'] ?: null,$data['phone'] ?: null,$data['department'] ?: null,$data['position'] ?: null,$data['notes'] ?: null,$actor]);
            $id = (int) $this->db->lastInsertId();
            $card = $this->insertCard($id,$uid,$actor);
            $this->history($id,'registered',null,['id'=>$card,'uid'=>$uid],'Pendaftaran anggota dan kartu pertama',$actor);
            return $id;
        });
    }
    public function add(int $memberId,string $rawUid,string $reason,?int $actor): int
    {
        $uid = $this->uid($rawUid); $reason = $this->reason($reason);
        return $this->transaction(function () use ($memberId,$uid,$reason,$actor): int {
            $member = $this->member($memberId);
            if ($member['status']!=='active') { throw new DomainException('Aktifkan anggota terlebih dahulu sebelum mendaftarkan kartu.'); }
            $id = $this->insertCard($memberId,$uid,$actor);
            $this->history($memberId,'registered',null,['id'=>$id,'uid'=>$uid],$reason,$actor);
            return $id;
        });
    }
    public function replace(int $memberId,int $oldId,string $rawUid,string $reason,?int $actor): int
    {
        $uid = $this->uid($rawUid); $reason = $this->reason($reason);
        return $this->transaction(function () use ($memberId,$oldId,$uid,$reason,$actor): int {
            $member = $this->member($memberId); $old = $this->card($memberId,$oldId);
            if ($member['status']!=='active') { throw new DomainException('Anggota harus aktif untuk mengganti kartu.'); }
            $used = $this->db->prepare("SELECT id FROM card_history WHERE old_card_id=? AND action='replaced' LIMIT 1");
            $used->execute([$oldId]);
            if ($used->fetchColumn()) { throw new DomainException('Kartu ini sudah diganti. Tidak ada penggantian baru disimpan.'); }
            $id = $this->insertCard($memberId,$uid,$actor);
            $this->db->prepare('UPDATE rfid_cards SET is_active=0 WHERE id=?')->execute([$oldId]);
            $this->history($memberId,'replaced',$old,['id'=>$id,'uid'=>$uid],$reason,$actor);
            return $id;
        });
    }
    public function setActive(int $memberId,int $cardId,bool $active,string $reason,?int $actor): void
    {
        $reason = $this->reason($reason);
        $this->transaction(function () use ($memberId,$cardId,$active,$reason,$actor): void {
            $member = $this->member($memberId); $card = $this->card($memberId,$cardId);
            if ((bool) $card['is_active']===$active) { throw new DomainException('Status kartu sudah sama. Tidak ada perubahan disimpan.'); }
            if ($active) {
                if ($member['status']!=='active') { throw new DomainException('Anggota harus aktif.'); }
                $stmt = $this->db->prepare("SELECT id FROM card_history WHERE old_card_id=? AND action='replaced' LIMIT 1"); $stmt->execute([$cardId]);
                if ($stmt->fetchColumn()) { throw new DomainException('Kartu yang sudah diganti tidak dapat diaktifkan kembali demi keamanan.'); }
            }
            $this->db->prepare('UPDATE rfid_cards SET is_active=? WHERE id=?')->execute([$active ? 1:0,$cardId]);
            $this->history($memberId,$active ? 'activated':'deactivated',$card,$card,$reason,$actor);
        });
    }
}
