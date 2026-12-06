<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/validation.php';
require_permission('users.manage');
$db = get_db();
$pageTitle = 'Akun Grup'; $activeMenu = 'users';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require(); validate_form_input('users.php');
    $action = post_param('action');
    $id = (int) ($_POST['id'] ?? 0);
    try {
        $db->beginTransaction();
        // Serialize role changes/password resets and preserve one active group admin.
        $db->query("SELECT id FROM roles WHERE name IN ('admin','anggota') ORDER BY id FOR UPDATE")->fetchAll();
        $target = null;
        if ($action !== 'create') {
            $stmt = $db->prepare('SELECT u.*,r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? FOR UPDATE');
            $stmt->execute([$id]); $target = $stmt->fetch();
            if (!$target) { throw new DomainException('Akun tidak ditemukan dalam grup ini.'); }
        }
        if ($action === 'reset_password') {
            $password = (string) ($_POST['password'] ?? '');
            if (strlen($password)<8 || strlen($password)>72) { throw new DomainException('Password harus 8–72 byte.'); }
            $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
        } elseif (in_array($action,['create','update'],true)) {
            $role = post_param('role');
            if (!in_array($role,['admin','anggota'],true)) { throw new DomainException('Role hanya admin atau anggota.'); }
            $name = post_param('name'); $email = post_param('email'); $username = post_param('username');
            $active = post_param('is_active','1') === '1' ? 1 : 0;
            if ($name === '' || !filter_var($email,FILTER_VALIDATE_EMAIL)) { throw new DomainException('Nama dan email valid wajib diisi.'); }
            $memberId = $role === 'anggota' ? (int) ($_POST['member_id'] ?? 0) : null;
            if ($role === 'anggota') {
                $stmt = $db->prepare('SELECT id FROM members WHERE id=? FOR UPDATE');
                $stmt->execute([$memberId]);
                if (!$stmt->fetchColumn()) { throw new DomainException('Akun anggota wajib dihubungkan ke anggota grup ini.'); }
            }
            $stmt = $db->prepare('SELECT id FROM roles WHERE name=?'); $stmt->execute([$role]); $roleId = $stmt->fetchColumn();
            if (!$roleId) { throw new DomainException('Jalankan migrasi role grup terlebih dahulu.'); }
            if ($action === 'update') {
                $self = !is_superadmin() && $id === (int) current_user()['id'];
                if ($self && (!$active || $role !== 'admin')) { throw new DomainException('Admin tidak dapat menonaktifkan/menurunkan akun sendiri.'); }
                if ($target['role_name'] === 'admin' && (int) $target['is_active'] && (!$active || $role !== 'admin')) {
                    $admins = (int) $db->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='admin' AND u.is_active=1")->fetchColumn();
                    if ($admins <= 1) { throw new DomainException('Admin aktif terakhir wajib dipertahankan.'); }
                }
                $db->prepare('UPDATE users SET name=?,email=?,role_id=?,member_id=?,is_active=? WHERE id=?')->execute([$name,$email,$roleId,$memberId,$active,$id]);
            } else {
                $password = (string) ($_POST['password'] ?? '');
                if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/D',$username) || strlen($password)<8 || strlen($password)>72) { throw new DomainException('Username 3–50 karakter dan password 8–72 byte wajib diisi.'); }
                $db->prepare('INSERT INTO users (role_id,member_id,name,username,email,password_hash,is_active) VALUES (?,?,?,?,?,?,?)')->execute([$roleId,$memberId,$name,$username,$email,password_hash($password,PASSWORD_DEFAULT),$active]);
                $id = (int) $db->lastInsertId();
            }
        } else { throw new DomainException('Aksi tidak dikenal.'); }
        $db->commit(); log_activity('user.'.$action,'user',(string) $id,'Mengelola akun grup');
        flash('success','Akun berhasil disimpan.');
    } catch (Throwable $error) {
        if ($db->inTransaction()) { $db->rollBack(); }
        error_log('Kelola akun gagal: '.$error->getMessage());
        flash('error',$error instanceof DomainException ? $error->getMessage() : 'Gagal menyimpan. Username/email/tautan anggota mungkin sudah dipakai.');
    }
    redirect('users.php');
}
$editUser = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare('SELECT u.*,r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?');
    $stmt->execute([(int) $_GET['edit']]); $editUser = $stmt->fetch() ?: null;
    if (!$editUser) { http_response_code(404); exit('Akun tidak ditemukan.'); }
}
$users = $db->query('SELECT u.*,r.name AS role_name,m.member_code FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN members m ON m.id=u.member_id ORDER BY u.name')->fetchAll();
$members = $db->query('SELECT id,member_code,full_name FROM members ORDER BY full_name')->fetchAll();
require __DIR__.'/includes/layout_header.php';
?>
<div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
<section class="bg-white border rounded-xl p-5 h-fit">
<h2 class="font-semibold mb-4"><?= $editUser ? 'Edit Akun' : 'Tambah Akun' ?></h2>
<form method="post" class="space-y-3 text-sm">
<?= csrf_field() ?><input type="hidden" name="action" value="<?= $editUser ? 'update':'create' ?>">
<?php if ($editUser): ?><input type="hidden" name="id" value="<?= e((string) $editUser['id']) ?>"><?php endif; ?>
<?php foreach (['name'=>'Nama','email'=>'Email'] as $key=>$label): ?>
<label class="block"><?= e($label) ?><input name="<?= e($key) ?>" type="<?= $key==='email' ? 'email':'text' ?>" required maxlength="100" class="block w-full border rounded-lg p-2" value="<?= e($editUser[$key] ?? '') ?>"></label>
<?php endforeach; ?>
<?php if (!$editUser): ?>
<label class="block">Username<input name="username" required pattern="[A-Za-z0-9_.-]{3,50}" class="block w-full border rounded-lg p-2" autocomplete="off"></label>
<label class="block">Password<input name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="block w-full border rounded-lg p-2"></label>
<?php endif; ?>
<label class="block">Role<select name="role" class="block w-full border rounded-lg p-2"><option value="admin" <?= ($editUser['role_name'] ?? '')==='admin' ? 'selected':'' ?>>Admin grup</option><option value="anggota" <?= ($editUser['role_name'] ?? '')==='anggota' ? 'selected':'' ?>>Anggota (data pribadi)</option></select></label>
<label class="block">Tautan anggota (wajib untuk role anggota)<select name="member_id" class="block w-full border rounded-lg p-2"><option value="">— Tidak ada (Admin) —</option>
<?php foreach ($members as $m): ?><option value="<?= e((string) $m['id']) ?>" <?= (int) ($editUser['member_id'] ?? 0)===(int) $m['id'] ? 'selected':'' ?>><?= e($m['member_code'].' — '.$m['full_name']) ?></option><?php endforeach; ?>
</select></label>
<label class="block">Status<select name="is_active" class="block w-full border rounded-lg p-2"><option value="1">Aktif</option><option value="0" <?= $editUser && !(int) $editUser['is_active'] ? 'selected':'' ?>>Nonaktif</option></select></label>
<button class="bg-blue-600 text-white px-4 py-2 rounded-lg">Simpan</button> <a href="users.php" class="text-blue-600">Batal / form baru</a>
</form>
<?php if ($editUser): ?>
<form method="post" class="border-t mt-4 pt-4 space-y-2" data-confirm="Reset password akun ini?">
<?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= e((string) $editUser['id']) ?>">
<label>Password baru<input name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="w-full border rounded-lg p-2"></label>
<button class="bg-yellow-600 text-white p-2 rounded-lg">Reset Password</button>
</form>
<?php endif; ?>
</section>
<section class="xl:col-span-2 bg-white border rounded-xl overflow-auto">
<table class="w-full text-sm text-left"><thead class="bg-gray-50"><tr><th class="p-3">Nama / Username</th><th>Role</th><th>Tautan</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
<?php foreach ($users as $u): ?><tr class="border-t"><td class="p-3"><?= e($u['name']) ?><div class="text-gray-500"><?= e($u['username']) ?></div></td><td><?= e($u['role_name']) ?></td><td><?= e($u['member_code'] ?? '—') ?></td><td><?= (int) $u['is_active'] ? 'Aktif':'Nonaktif' ?></td><td><a class="text-blue-600" href="users.php?edit=<?= e((string) $u['id']) ?>">Edit</a></td></tr><?php endforeach; ?>
</tbody></table>
</section></div>
<?php require __DIR__.'/includes/layout_footer.php'; ?>
