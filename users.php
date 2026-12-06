<?php
/**
 * Absensi Lite — Manajemen Pengguna (khusus Owner)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/validation.php';

require_permission('users.view');

$pageTitle = 'Manajemen Pengguna';
$activeMenu = 'users';
$db = get_db();
$me = current_user();

$roles = $db->query('SELECT * FROM roles ORDER BY id')->fetchAll();

// --- Aksi POST ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_permission('users.manage');
    csrf_require();
    validate_form_input('users.php');
    $action = post_param('action');

    if ($action === 'create') {
        $name = post_param('name');
        $username = post_param('username');
        $email = post_param('email');
        $password = (string) ($_POST['password'] ?? '');
        $roleId = (int) ($_POST['role_id'] ?? 0);

        if ($name === '' || $username === '' || $email === '' || strlen($password) < 8 || $roleId <= 0) {
            flash('error', 'Semua kolom wajib diisi dan password minimal 8 karakter.');
        } else {
            try {
                $stmt = $db->prepare(
                    'INSERT INTO users (role_id, name, username, email, password_hash, is_active)
                     VALUES (:role, :name, :username, :email, :hash, 1)'
                );
                $stmt->execute([
                    ':role' => $roleId, ':name' => $name, ':username' => $username, ':email' => $email,
                    ':hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newId = (int) $db->lastInsertId();
                log_activity('user.create', 'user', (string) $newId, 'Membuat akun ' . $username);
                flash('success', 'Pengguna berhasil dibuat.');
            } catch (PDOException $e) {
                error_log('user.create: ' . $e->getMessage());
                flash('error', 'Gagal membuat pengguna. Username atau email mungkin sudah dipakai.');
            }
        }
        redirect('users.php');
    }

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = post_param('name');
        $email = post_param('email');
        $roleId = (int) ($_POST['role_id'] ?? 0);
        $active = (int) ($_POST['is_active'] ?? 1) === 1 ? 1 : 0;

        if ($id <= 0 || $name === '' || $email === '' || $roleId <= 0) {
            flash('error', 'Data pengguna tidak valid.');
        } elseif ($id === (int) $me['id'] && ($active === 0 || $roleId !== (int) $me['role_id'])) {
            flash('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
        } else {
            try {
                $db->beginTransaction();
                $owners = $db->query("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='owner' AND u.is_active=1 FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
                $ownerRole = (int) $db->query("SELECT id FROM roles WHERE name='owner'")->fetchColumn();
                if (count($owners) === 1 && (int) $owners[0] === $id && ($roleId !== $ownerRole || !$active)) {
                    $db->rollBack(); flash('error','Owner aktif terakhir tidak dapat dinonaktifkan atau diturunkan.'); redirect('users.php');
                }
                $stmt = $db->prepare('UPDATE users SET name = :name, email = :email, role_id = :role, is_active = :active WHERE id = :id');
                $stmt->execute([':name' => $name, ':email' => $email, ':role' => $roleId, ':active' => $active, ':id' => $id]);
                $db->commit();
                log_activity('user.update', 'user', (string) $id, 'Mengubah akun #' . $id);
                flash('success', 'Pengguna berhasil diperbarui.');
            } catch (PDOException $e) {
                if ($db->inTransaction()) { $db->rollBack(); }
                error_log('user.update: ' . $e->getMessage());
                flash('error', 'Gagal memperbarui pengguna.');
            }
        }
        redirect('users.php');
    }

    if ($action === 'reset_password') {
        $id = (int) ($_POST['id'] ?? 0);
        $password = (string) ($_POST['password'] ?? '');
        if ($id <= 0 || strlen($password) < 8) {
            flash('error', 'Password baru minimal 8 karakter.');
        } else {
            try {
                $stmt = $db->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                $stmt->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':id' => $id]);
                log_activity('user.reset_password', 'user', (string) $id, 'Reset password akun #' . $id);
                flash('success', 'Password berhasil direset.');
            } catch (PDOException $e) {
                error_log('user.reset_password: ' . $e->getMessage());
                flash('error', 'Gagal mereset password.');
            }
        }
        redirect('users.php');
    }
}

$users = $db->query(
    'SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.name'
)->fetchAll();

$editUser = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editUser = $stmt->fetch() ?: null;
}

require __DIR__ . '/includes/layout_header.php';
?>
<div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
  <div class="bg-white rounded-xl border border-gray-200 p-5 h-fit">
    <h2 class="font-semibold mb-4"><?= $editUser ? 'Edit Pengguna' : 'Tambah Pengguna' ?></h2>
    <form method="post" action="users.php" class="space-y-3 text-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $editUser ? 'update' : 'create' ?>">
      <?php if ($editUser): ?><input type="hidden" name="id" value="<?= e((string) $editUser['id']) ?>"><?php endif; ?>
      <div>
        <label class="block font-medium mb-1">Nama *</label>
        <input name="name" required class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($editUser['name'] ?? '') ?>">
      </div>
      <?php if (!$editUser): ?>
      <div>
        <label class="block font-medium mb-1">Username *</label>
        <input name="username" required class="w-full border border-gray-300 rounded-lg px-3 py-2" value="">
      </div>
      <?php endif; ?>
      <div>
        <label class="block font-medium mb-1">Email *</label>
        <input name="email" type="email" required class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($editUser['email'] ?? '') ?>">
      </div>
      <div>
        <label class="block font-medium mb-1">Role *</label>
        <select name="role_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2">
          <?php foreach ($roles as $r): ?>
            <option value="<?= e((string) $r['id']) ?>" <?= ($editUser && (int) $editUser['role_id'] === (int) $r['id']) ? 'selected' : '' ?>><?= e(ucfirst($r['name'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if (!$editUser): ?>
      <div>
        <label class="block font-medium mb-1">Password * (min. 8 karakter)</label>
        <input name="password" type="password" required minlength="8" class="w-full border border-gray-300 rounded-lg px-3 py-2">
      </div>
      <?php else: ?>
      <div>
        <label class="block font-medium mb-1">Status</label>
        <select name="is_active" class="w-full border border-gray-300 rounded-lg px-3 py-2">
          <option value="1" <?= (int) $editUser['is_active'] === 1 ? 'selected' : '' ?>>Aktif</option>
          <option value="0" <?= (int) $editUser['is_active'] === 0 ? 'selected' : '' ?>>Nonaktif</option>
        </select>
      </div>
      <?php endif; ?>
      <div class="flex gap-2">
        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2 font-medium"><?= $editUser ? 'Simpan' : 'Tambah' ?></button>
        <?php if ($editUser): ?><a href="users.php" class="px-4 py-2 border border-gray-300 rounded-lg">Batal</a><?php endif; ?>
      </div>
    </form>

    <?php if ($editUser): ?>
    <form method="post" action="users.php" class="mt-4 pt-4 border-t border-gray-200 space-y-2 text-sm" data-confirm="Reset password pengguna ini?">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="id" value="<?= e((string) $editUser['id']) ?>">
      <label class="block font-medium">Password Baru (min. 8 karakter)</label>
      <input name="password" type="password" required minlength="8" class="w-full border border-gray-300 rounded-lg px-3 py-2">
      <button type="submit" class="bg-yellow-600 hover:bg-yellow-700 text-white rounded-lg px-4 py-2 font-medium">Reset Password</button>
    </form>
    <?php endif; ?>
  </div>

  <div class="xl:col-span-2 bg-white rounded-xl border border-gray-200">
    <div class="table-responsive">
      <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-left">
          <tr>
            <th class="px-5 py-3 font-medium">Nama</th>
            <th class="px-5 py-3 font-medium">Username</th>
            <th class="px-5 py-3 font-medium">Role</th>
            <th class="px-5 py-3 font-medium">Status</th>
            <th class="px-5 py-3 font-medium">Login Terakhir</th>
            <th class="px-5 py-3 font-medium">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($users as $u): ?>
            <tr>
              <td class="px-5 py-3 font-medium"><?= e($u['name']) ?><?php if ((int) $u['id'] === (int) $me['id']): ?> <span class="badge badge-blue">Anda</span><?php endif; ?></td>
              <td class="px-5 py-3"><?= e($u['username']) ?></td>
              <td class="px-5 py-3"><span class="badge badge-gray capitalize"><?= e($u['role_name']) ?></span></td>
              <td class="px-5 py-3"><?php if ((int) $u['is_active'] === 1): ?><span class="badge badge-green">Aktif</span><?php else: ?><span class="badge badge-red">Nonaktif</span><?php endif; ?></td>
              <td class="px-5 py-3"><?= e(format_datetime($u['last_login_at'])) ?></td>
              <td class="px-5 py-3"><a href="users.php?edit=<?= e((string) $u['id']) ?>" class="text-blue-600 hover:underline">Edit</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
