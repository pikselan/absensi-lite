<?php
declare(strict_types=1);

/** Snapshot current ownership only. Does not fabricate past assignments or alter existing data. */
function baseline_card_history(PDO $db): int
{
    $db->beginTransaction();
    try {
        $suffix = $db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
        if (!$db->query('SELECT id FROM attendance_settings WHERE id=1'.$suffix)->fetch()) { throw new RuntimeException('Pengaturan aplikasi tidak tersedia.'); }
        $stmt = $db->prepare("INSERT INTO card_history (member_id,action,new_card_id,new_uid,reason,baseline_card_id)
            SELECT c.member_id,'baseline',c.id,c.uid,?,c.id FROM rfid_cards c
            WHERE NOT EXISTS (SELECT 1 FROM card_history h WHERE h.old_card_id=c.id OR h.new_card_id=c.id)");
        $stmt->execute(['Kartu sudah terdaftar sebelum fitur riwayat. Waktu ini adalah waktu pencatatan data lama, bukan waktu pendaftaran atau penggantian sebelumnya.']);
        $count = $stmt->rowCount();
        $db->commit(); return $count;
    } catch (Throwable $error) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $error;
    }
}
