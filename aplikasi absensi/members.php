<?php
/**
 * Absensi Lite — Manajemen Anggota
 * Tambah, edit, nonaktifkan/aktifkan, dan lihat anggota.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/validation.php';

require_permission('members.view');

$pageTitle = 'Manajemen Anggota';
$activeMenu = 'members';
$db = get_db();

// --- Aksi POST ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    validate_form_input('members.php');
    $action = post_param('action');

    if ($action === 'create') {
        require_permission('members.create');
        $code = post_param('member_code');
        $name = post_param('full_name');
        $email = post_param('email');
        $phone = post_param('phone');
        $dept = post_param('department');
        $pos = post_param('position');
        $notes = post_param('notes');

        if ($code === '' || $name === '') {
            flash('error', 'Kode anggota dan nama wajib diisi.');
        } else {
            try {
                $stmt = $db->prepare(
                    'INSERT INTO members (member_code, full_name, email, phone, department, position, status, notes, created_by)
                     VALUES (:code, :name, :email, :phone, :dept, :pos, :status, :notes, :by)'
                );
                $stmt->execute([
                    ':code' => $code, ':name' => $name,
                    ':email' => $email !== '' ? $email : null,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':dept' => $dept !== '' ? $dept : null,
                    ':pos' => $pos !== '' ? $pos : null,
                    ':status' => 'active', ':notes' => $notes !== '' ? $notes : null,
                    ':by' => current_user()['id'],
                ]);
                $newId = (int) $db->lastInsertId();
                log_activity('member.create', 'member', (string) $newId, 'Menambah anggota ' . $code . ' (' . $name . ')');
                flash('success', 'Anggota berhasil ditambahkan.');
            } catch (PDOException $e) {
                error_log('member.create: ' . $e->getMessage());
                flash('error', 'Gagal menambah anggota. Kode anggota mungkin sudah dipakai.');
            }
        }
        redirect('members.php');
    }

    if ($action === 'update') {
        require_permission('members.edit');
        $id = (int) ($_POST['id'] ?? 0);
        $code = post_param('member_code');
        $name = post_param('full_name');
        $email = post_param('email');
        $phone = post_param('phone');
        $dept = post_param('department');
        $pos = post_param('position');
        if (!has_permission('members.deactivate')) {
            $check = $db->prepare('SELECT status FROM members WHERE id = ?');
            $check->execute([$id]);
            $status = (string) $check->fetchColumn();
        } else {
            $status = post_param('status') === 'inactive' ? 'inactive' : 'active';
        }
        $notes = post_param('notes');

        if ($id <= 0 || $code === '' || $name === '') {
            flash('error', 'Data tidak valid.');
        } else {
            try {
                $stmt = $db->prepare(
                    'UPDATE members SET member_code = :code, full_name = :name, email = :email,
                     phone = :phone, department = :dept, position = :pos, status = :status, notes = :notes
                     WHERE id = :id'
                );
                $stmt->execute([
                    ':code' => $code, ':name' => $name,
                    ':email' => $email !== '' ? $email : null,
                    ':phone' => $phone !== '' ? $phone : null,
                    ':dept' => $dept !== '' ? $dept : null,
                    ':pos' => $pos !== '' ? $pos : null,
                    ':status' => $status, ':notes' => $notes !== '' ? $notes : null,
                    ':id' => $id,
                ]);
                log_activity('member.update', 'member', (string) $id, 'Mengubah anggota ' . $code);
                flash('success', 'Anggota berhasil diperbarui.');
            } catch (PDOException $e) {
                error_log('member.update: ' . $e->getMessage());
                flash('error', 'Gagal memperbarui anggota. Kode anggota mungkin sudah dipakai.');
            }
        }
        redirect('members.php');
    }

    if ($action === 'toggle_status') {
        require_permission('members.deactivate');
        $id = (int) ($_POST['id'] ?? 0);
        $newStatus = post_param('status') === 'inactive' ? 'inactive' : 'active';
        try {
            $stmt = $db->prepare('UPDATE members SET status = :status WHERE id = :id');
            $stmt->execute([':status' => $newStatus, ':id' => $id]);
            log_activity('member.' . ($newStatus === 'inactive' ? 'deactivate' : 'activate'), 'member', (string) $id, 'Status anggota diubah menjadi ' . $newStatus);
            flash('success', $newStatus === 'inactive' ? 'Anggota dinonaktifkan.' : 'Anggota diaktifkan kembali.');
        } catch (PDOException $e) {
            error_log('member.toggle: ' . $e->getMessage());
            flash('error', 'Gagal mengubah status anggota.');
        }
        redirect('members.php');
    }
}

// --- Daftar anggota (filter + pagination) ------------------------------------
$q = get_param('q');
$statusFilter = get_param('status');
[$page, $perPage, $offset] = pagination_params();

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(m.full_name LIKE :search0 OR m.member_code LIKE :search1 OR m.department LIKE :search2)';
    $params[':search0'] = '%' . $q . '%';
$params[':search1'] = '%' . $q . '%';
$params[':search2'] = '%' . $q . '%';
}
if (in_array($statusFilter, ['active', 'inactive'], true)) {
    $where[] = 'm.status = :status';
    $params[':status'] = $statusFilter;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $db->prepare("SELECT COUNT(*) FROM members m $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$listStmt = $db->prepare(
    "SELECT m.*, (SELECT COUNT(*) FROM rfid_cards c WHERE c.member_id = m.id AND c.is_active = 1) AS active_cards
     FROM members m $whereSql ORDER BY m.full_name ASC LIMIT $perPage OFFSET $offset"
);
$listStmt->execute($params);
$members = $listStmt->fetchAll();

// Data untuk form edit
$editMember = null;
if (isset($_GET['edit']) && has_permission('members.edit')) {
    $stmt = $db->prepare('SELECT * FROM members WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editMember = $stmt->fetch() ?: null;
}

require __DIR__ . '/includes/layout_header.php';
?>
<div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
  <!-- Form tambah / edit -->
  <?php if (has_permission('members.create') || $editMember): ?>
  <div class="bg-white rounded-xl border border-gray-200 p-5 h-fit">
    <h2 class="font-semibold mb-4"><?= $editMember ? 'Edit Anggota' : 'Tambah Anggota' ?></h2>
    <form method="post" action="members.php" class="space-y-3 text-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $editMember ? 'update' : 'create' ?>">
      <?php if ($editMember): ?><input type="hidden" name="id" value="<?= e((string) $editMember['id']) ?>"><?php endif; ?>
      <div>
        <label class="block font-medium mb-1">Kode Anggota *</label>
        <input name="member_code" required class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($editMember['member_code'] ?? '') ?>" placeholder="mis. AGT-001">
      </div>
      <div>
        <label class="block font-medium mb-1">Nama Lengkap *</label>
        <input name="full_name" required class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($editMember['full_name'] ?? '') ?>">
      </div>
      <div>
        <label class="block font-medium mb-1">Email</label>
        <input name="email" type="email" class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($editMember['email'] ?? '') ?>">
      </div>
      <div>
        <label class="block font-medium mb-1">No. Telepon</label>
        <input name="phone" class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($editMember['phone'] ?? '') ?>">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-medium mb-1">Departemen</label>
          <input name="department" class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($editMember['department'] ?? '') ?>">
        </div>
        <div>
          <label class="block font-medium mb-1">Jabatan</label>
          <input name="position" class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($editMember['position'] ?? '') ?>">
        </div>
      </div>
      <?php if ($editMember && has_permission('members.deactivate')): ?>
      <div>
        <label class="block font-medium mb-1">Status</label>
        <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2">
          <option value="active" <?= ($editMember['status'] ?? '') === 'active' ? 'selected' : '' ?>>Aktif</option>
          <option value="inactive" <?= ($editMember['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
        </select>
      </div>
      <?php endif; ?>
      <div>
        <label class="block font-medium mb-1">Catatan</label>
        <textarea name="notes" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2"><?= e($editMember['notes'] ?? '') ?></textarea>
      </div>
      <div class="flex gap-2">
        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2 font-medium"><?= $editMember ? 'Simpan' : 'Tambah' ?></button>
        <?php if ($editMember): ?><a href="members.php" class="px-4 py-2 border border-gray-300 rounded-lg">Batal</a><?php endif; ?>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <!-- Tabel daftar -->
  <div class="<?= has_permission('members.create') ? 'xl:col-span-2' : 'xl:col-span-3' ?> bg-white rounded-xl border border-gray-200">
    <div class="px-5 py-4 border-b border-gray-200">
      <form method="get" action="members.php" class="flex flex-wrap gap-2">
        <input name="q" value="<?= e($q) ?>" placeholder="Cari nama / kode / departemen…"
               class="flex-1 min-w-[200px] border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
          <option value="">Semua status</option>
          <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Aktif</option>
          <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
        </select>
        <button type="submit" class="bg-gray-800 text-white rounded-lg px-4 py-2 text-sm">Cari</button>
        <?php if ($q !== '' || $statusFilter !== ''): ?><a href="members.php" class="px-4 py-2 border border-gray-300 rounded-lg text-sm">Reset</a><?php endif; ?>
      </form>
    </div>
    <div class="table-responsive">
      <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-left">
          <tr>
            <th class="px-5 py-3 font-medium">Kode</th>
            <th class="px-5 py-3 font-medium">Nama</th>
            <th class="px-5 py-3 font-medium">Departemen</th>
            <th class="px-5 py-3 font-medium">Kartu</th>
            <th class="px-5 py-3 font-medium">Status</th>
            <th class="px-5 py-3 font-medium">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (!$members): ?>
            <tr><td colspan="6" class="px-5 py-8 text-center text-gray-400">Tidak ada anggota ditemukan.</td></tr>
          <?php endif; ?>
          <?php foreach ($members as $m): ?>
            <tr>
              <td class="px-5 py-3 whitespace-nowrap font-medium"><?= e($m['member_code']) ?></td>
              <td class="px-5 py-3">
                <div><?= e($m['full_name']) ?></div>
                <div class="text-xs text-gray-400"><?= e($m['email'] ?? '') ?></div>
                <details class="text-xs text-gray-500 mt-1"><summary class="cursor-pointer">Detail anggota</summary>
                  <div>Telepon: <?= e($m['phone'] ?? '-') ?></div>
                  <div>Jabatan: <?= e($m['position'] ?? '-') ?></div>
                  <div class="whitespace-pre-wrap"><?= e($m['notes'] ?? '') ?></div>
                </details>
              </td>
              <td class="px-5 py-3"><?= e($m['department'] ?? '-') ?></td>
              <td class="px-5 py-3"><?= e((string) $m['active_cards']) ?> aktif</td>
              <td class="px-5 py-3">
                <?php if ($m['status'] === 'active'): ?><span class="badge badge-green">Aktif</span><?php else: ?><span class="badge badge-red">Nonaktif</span><?php endif; ?>
              </td>
              <td class="px-5 py-3 whitespace-nowrap">
                <?php if (has_permission('members.edit')): ?>
                  <a href="members.php?edit=<?= e((string) $m['id']) ?>" class="text-blue-600 hover:underline">Edit</a>
                <?php endif; ?>
                <?php if (has_permission('members.deactivate')): ?>
                  <form method="post" action="members.php" class="inline" data-confirm="<?= $m['status'] === 'active' ? 'Nonaktifkan anggota ini?' : 'Aktifkan kembali anggota ini?' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="id" value="<?= e((string) $m['id']) ?>">
                    <input type="hidden" name="status" value="<?= $m['status'] === 'active' ? 'inactive' : 'active' ?>">
                    <button type="submit" class="text-red-600 hover:underline ml-2"><?= $m['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="px-5 py-3 border-t border-gray-200 flex items-center justify-between text-sm text-gray-500">
      <span><?= e((string) $total) ?> data · Halaman <?= e((string) $page) ?> dari <?= e((string) $totalPages) ?></span>
      <div class="flex gap-2">
        <?php if ($page > 1): ?><a href="<?= e(page_url($page - 1)) ?>" class="px-3 py-1 border border-gray-300 rounded-lg">Sebelumnya</a><?php endif; ?>
        <?php if ($page < $totalPages): ?><a href="<?= e(page_url($page + 1)) ?>" class="px-3 py-1 border border-gray-300 rounded-lg">Berikutnya</a><?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
