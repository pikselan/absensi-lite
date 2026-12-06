<?php
/**
 * Absensi Lite — Manajemen Anggota
 * Tambah, edit, nonaktifkan/aktifkan, dan lihat anggota.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/validation.php';
require_once __DIR__ . '/src/MemberCards.php';

require_permission('members.view');

$pageTitle = 'Anggota & Kartu';
$activeMenu = 'members';
$db = get_db();
$historyReady = true;
try { $db->query('SELECT id FROM card_history LIMIT 0'); }
catch (PDOException $error) { $historyReady = false; }
$cardManager = new MemberCards($db);

// --- Aksi POST ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    validate_form_input('members.php');
    $action = post_param('action');

    if ($action === 'create') {
        require_permission('members.create');
        require_permission('cards.create');
        try {
            if (!$historyReady) { throw new DomainException('Pembaruan aplikasi belum selesai. Hubungi pengelola sebelum mendaftarkan anggota dan kartu.'); }
            $data = [];
            foreach (['member_code','full_name','email','phone','department','position','notes'] as $field) { $data[$field] = post_param($field); }
            $newId = $cardManager->createMember($data,post_param('uid'),(int) current_user()['id']);
            flash('success','Anggota dan kartu berhasil didaftarkan.');
            redirect('members.php?view='.$newId);
        } catch (Throwable $error) {
            error_log('member.create: '.$error->getMessage());
            flash('error',$error instanceof DomainException ? $error->getMessage() : 'Gagal mendaftarkan anggota dan kartu. Kode anggota atau nomor kartu mungkin sudah dipakai. Tidak ada data baru disimpan.');
        }
        redirect('members.php');
    }
    if (in_array($action,['card_add','card_replace','card_status'],true)) {
        $permission = ['card_add'=>'cards.create','card_replace'=>'cards.replace','card_status'=>'cards.deactivate'][$action];
        require_permission($permission);
        $memberId = (int) ($_POST['member_id'] ?? 0);
        try {
            if (!$historyReady) { throw new DomainException('Pembaruan aplikasi belum selesai. Hubungi pengelola sebelum mengubah kartu.'); }
            $actor = (int) current_user()['id']; $reason = post_param('reason');
            if ($action==='card_add') { $cardManager->add($memberId,post_param('uid'),$reason,$actor); }
            elseif ($action==='card_replace') { $cardManager->replace($memberId,(int) ($_POST['card_id'] ?? 0),post_param('uid'),$reason,$actor); }
            else {
                if (!in_array(post_param('is_active'),['0','1'],true)) { throw new DomainException('Status kartu tidak valid.'); }
                $cardManager->setActive($memberId,(int) ($_POST['card_id'] ?? 0),post_param('is_active')==='1',$reason,$actor);
            }
            flash('success','Perubahan kartu berhasil disimpan dan dicatat dalam riwayat.');
        } catch (Throwable $error) {
            error_log('member.card: '.$error->getMessage());
            flash('error',$error instanceof DomainException ? $error->getMessage() : 'Perubahan kartu gagal. Nomor kartu mungkin sudah dipakai. Tidak ada perubahan disimpan.');
        }
        redirect('members.php?view='.$memberId.'#member-cards');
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
    $where[] = '(m.full_name LIKE :search0 OR m.member_code LIKE :search1 OR m.department LIKE :search2 OR EXISTS (SELECT 1 FROM rfid_cards sc WHERE sc.member_id=m.id AND sc.uid LIKE :search3))';
    $params[':search0'] = '%' . $q . '%';
    $params[':search1'] = '%' . $q . '%';
    $params[':search2'] = '%' . $q . '%';
    $params[':search3'] = '%' . (is_valid_uid(normalize_uid($q)) ? normalize_uid($q) : $q) . '%';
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
    "SELECT m.* FROM members m $whereSql ORDER BY m.full_name ASC LIMIT $perPage OFFSET $offset"
);
$listStmt->execute($params);
$members = $listStmt->fetchAll();
$memberCards = [];
if ($members) {
    $ids = array_column($members,'id');
    $stmt = $db->prepare('SELECT member_id,uid,is_active FROM rfid_cards WHERE member_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY is_active DESC,id DESC');
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $card) { $memberCards[(int) $card['member_id']][] = $card; }
}

// Data untuk form edit
$editMember = null;
if (isset($_GET['edit']) && has_permission('members.edit')) {
    $stmt = $db->prepare('SELECT * FROM members WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editMember = $stmt->fetch() ?: null;
}

$selectedMember = null;
$selectedId = (int) ($_GET['view'] ?? ($editMember['id'] ?? 0));
if ($selectedId>0) {
    $stmt = $db->prepare('SELECT * FROM members WHERE id=?'); $stmt->execute([$selectedId]);
    $selectedMember = $stmt->fetch() ?: null;
    if (!$selectedMember) { http_response_code(404); exit('Anggota tidak ditemukan.'); }
}
require __DIR__ . '/includes/layout_header.php';
?>
<?php if (!$historyReady): ?><div class="bg-yellow-50 border border-yellow-200 p-4 rounded-xl mb-4">Pembaruan riwayat kartu belum selesai. Hubungi pengelola aplikasi sebelum menambah anggota atau mengubah kartu. Data lama tetap tersimpan.</div><?php endif; ?>
<?php if ($selectedMember): require __DIR__.'/includes/member_cards_panel.php'; endif; ?>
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
      <?php if (!$editMember): ?>
      <div><label class="block font-medium mb-1">Nomor Kartu Pertama *</label>
        <input name="uid" required maxlength="64" class="w-full border border-gray-300 rounded-lg px-3 py-2 font-mono uppercase" placeholder="Contoh: A1B2C3D4">
        <p class="text-xs text-gray-500 mt-1">Anggota dan kartu didaftarkan bersama. Gunakan nomor dari pembaca kartu.</p>
      </div>
      <?php endif; ?>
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
        <input name="q" value="<?= e($q) ?>" placeholder="Cari nama / kode / nomor kartu…"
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
              <td class="px-5 py-3">
                <?php if (empty($memberCards[(int) $m['id']])): ?><span class="text-yellow-700">Belum ada kartu — lengkapi</span><?php endif; ?>
                <?php foreach ($memberCards[(int) $m['id']] ?? [] as $card): ?><div class="font-mono text-xs <?= (int) $card['is_active'] ? 'text-gray-800':'text-gray-400' ?>"><?= e($card['uid']) ?> · <?= (int) $card['is_active'] ? 'Aktif':'Nonaktif' ?></div><?php endforeach; ?>
                <a class="text-blue-600 text-xs" href="members.php?view=<?= e((string) $m['id']) ?>#member-cards">Kartu &amp; riwayat</a>
              </td>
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
