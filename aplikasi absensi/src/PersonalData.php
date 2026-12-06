<?php
declare(strict_types=1);

/** Only accepts the refreshed authenticated identity, not member IDs from request input. */
function personal_member_id(array $identity): int
{
    if (($identity['role_name'] ?? '') !== 'anggota' || (int) ($identity['member_id'] ?? 0) < 1) {
        throw new DomainException('Identitas anggota wajib tersedia.');
    }
    return (int) $identity['member_id'];
}

function personal_profile(PDO $db, array $identity): ?array
{
    $stmt = $db->prepare('SELECT member_code,full_name,email,phone,department,position,status FROM members WHERE id=?');
    $stmt->execute([personal_member_id($identity)]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function personal_cards(PDO $db, array $identity): array
{
    $stmt = $db->prepare('SELECT uid,label,is_active FROM rfid_cards WHERE member_id=? ORDER BY id');
    $stmt->execute([personal_member_id($identity)]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function personal_records(PDO $db, array $identity, string $from, string $until, int $perPage, int $offset): array
{
    if (!in_array($perPage,[10,15,25,50],true) || $offset<0) { throw new InvalidArgumentException('Pagination tidak valid.'); }
    $params = [personal_member_id($identity),$from,$until];
    $where = 'member_id=? AND server_time>=? AND server_time<?';
    $stmt = $db->prepare("SELECT COUNT(*) FROM attendance_records WHERE $where");
    $stmt->execute($params); $total = (int) $stmt->fetchColumn();
    $stmt = $db->prepare("SELECT server_time,attendance_type,status,is_late FROM attendance_records WHERE $where ORDER BY server_time DESC,id DESC LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);
    return ['total'=>$total,'records'=>$stmt->fetchAll(PDO::FETCH_ASSOC)];
}
