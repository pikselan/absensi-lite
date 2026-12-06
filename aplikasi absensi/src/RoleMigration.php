<?php
declare(strict_types=1);

/** Additive, resumable MySQL migration. Caller must stop traffic and take a verified backup. */
function migrate_group_roles(PDO $db): array
{
    foreach (['roles','users','members','attendance_records'] as $table) {
        $check = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
        $check->execute([$table]);
        if (!(int) $check->fetchColumn()) { throw new RuntimeException('Skema grup tidak lengkap: '.$table); }
    }
    $lock = $db->query("SELECT GET_LOCK(CONCAT('absensi_roles_',LEFT(SHA2(DATABASE(),256),32)),10)")->fetchColumn();
    if ((int) $lock !== 1) { throw new RuntimeException('Migrasi grup sedang berjalan.'); }
    try {
        $db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(64) NOT NULL PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        $done = $db->prepare('SELECT version FROM schema_migrations WHERE version=?');
        $done->execute(['roles_v3']);
        if ($done->fetchColumn()) { return ['already_applied'=>true,'admins'=>0,'disabled_legacy'=>0]; }
        $column = $db->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='member_id'")->fetchColumn();
        if (!(int) $column) { $db->exec('ALTER TABLE users ADD COLUMN member_id INT UNSIGNED NULL'); }
        $index = $db->query("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='users' AND index_name='uq_users_member'")->fetchColumn();
        if (!(int) $index) { $db->exec('ALTER TABLE users ADD UNIQUE KEY uq_users_member (member_id)'); }
        $fk = $db->query("SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='users' AND constraint_name='fk_users_member'")->fetchColumn();
        if (!(int) $fk) { $db->exec('ALTER TABLE users ADD CONSTRAINT fk_users_member FOREIGN KEY (member_id) REFERENCES members(id) ON UPDATE CASCADE ON DELETE RESTRICT'); }
        $db->beginTransaction();
        $db->exec("INSERT INTO roles(name,description) VALUES ('admin','Administrator grup'),('anggota','Data pribadi saja') ON DUPLICATE KEY UPDATE description=VALUES(description)");
        $admin = (int) $db->query("SELECT id FROM roles WHERE name='admin'")->fetchColumn();
        $anggota = (int) $db->query("SELECT id FROM roles WHERE name='anggota'")->fetchColumn();
        $stmt = $db->prepare("UPDATE users u JOIN roles r ON r.id=u.role_id SET u.role_id=?,u.member_id=NULL WHERE r.name='owner'");
        $stmt->execute([$admin]); $admins = $stmt->rowCount();
        // Unknown/local legacy superadmin roles must NEVER acquire global privileges.
        $stmt = $db->prepare("UPDATE users u JOIN roles r ON r.id=u.role_id SET u.role_id=?,u.is_active=0,u.member_id=NULL WHERE r.name NOT IN ('admin','anggota')");
        $stmt->execute([$anggota]); $disabled = $stmt->rowCount();
        $db->prepare("INSERT INTO activity_logs(action,entity,description) VALUES ('migration.roles_v3','users',?)")->execute(['Migrasi role: '.$admins.' owner menjadi admin; '.$disabled.' akun legacy dinonaktifkan untuk ditautkan manual.']);
        $db->prepare('INSERT INTO schema_migrations(version) VALUES (?)')->execute(['roles_v3']);
        $db->commit();
        return ['already_applied'=>false,'admins'=>$admins,'disabled_legacy'=>$disabled];
    } catch (Throwable $error) {
        if ($db->inTransaction()) { $db->rollBack(); }
        throw $error;
    } finally { $db->query("SELECT RELEASE_LOCK(CONCAT('absensi_roles_',LEFT(SHA2(DATABASE(),256),32)))")->fetchColumn(); }
}
