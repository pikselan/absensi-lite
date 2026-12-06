<?php
/**
 * Absensi Lite — Manajemen Kartu RFID
 * Registrasi UID ke anggota. Satu anggota boleh punya banyak kartu.
 * UID harus unik (ternormalisasi: huruf besar, tanpa pemisah).
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/validation.php';

require_permission('cards.view');

$pageTitle = 'Manajemen Kartu RFID';
$activeMenu = 'cards';
$db = get_db();

// --- Aksi POST ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    validate_form_input('cards.php');
    $action = post_param('action');

    if ($action === 'create') {
        require_permission('cards.create');
        $memberId = (int) ($_POST['member_id'] ?? 0);
        $uid = normalize_uid(post_param('uid'));
        $label = post_param('label');

        if ($memberId <= 0 || $uid === '') {
            flash('error', 'Anggota dan UID kartu wajib diisi.');
        } elseif (!is_valid_uid($uid)) {
            flash('error', 'Format UID tidak valid. UID harus 4–20 karakter heksadesimal (0-9, A-F).');
        } else {
            try {
                $stmt = $db->prepare(
                    'INSERT INTO rfid_cards (member_id, uid, label, is_active, registered_by)
                     VALUES (:member, :uid, :label, 1, :by)'
                );
                $stmt->execute([
                    ':member' => $memberId, ':uid' => $uid,
                    ':label' => $label !== '' ? $label : null,
                    ':by' => current_user()['id'],
                ]);
                $newId = (int) $db->lastInsertId();
                log_activity('card.create', 'rfid_card', (string) $newId, 'Registrasi kartu UID ' . $uid . ' ke anggota #' . $memberId);
                flash('success', 'Kartu RFID berhasil didaftarkan.');
            } catch (PDOException $e) {
                error_log('card.create: ' . $e->getMessage());
                flash('error', 'Gagal mendaftarkan kartu. UID mungkin sudah terdaftar ke anggota lain.');
            }
        }
        redirect('cards.php');
    }

    if ($action === 'update') {
        require_permission('cards.edit');
        $id = (int) ($_POST['id'] ?? 0);
        $memberId = (int) ($_POST['member_id'] ?? 0);
        $uid = normalize_uid(post_param('uid'));
        $label = post_param('label');

        if ($id <= 0 || $memberId <= 0 || !is_valid_uid($uid)) {
            flash('error', 'Data kartu tidak valid.');
        } else {
            try {
                $stmt = $db->prepare('UPDATE rfid_cards SET member_id = :member, uid = :uid, label = :label WHERE id = :id');
                $stmt->execute([':member' => $memberId, ':uid' => $uid, ':label' => $label !== '' ? $label : null, ':id' => $id]);
                log_activity('card.update', 'rfid_card', (string) $id, 'Mengubah kartu UID ' . $uid);
                flash('success', 'Kartu berhasil diperbarui.');
            } catch (PDOException $e) {
                error_log('card.update: ' . $e->getMessage());
                flash('error', 'Gagal memperbarui kartu. UID mungkin sudah dipakai kartu lain.');
            }
        }
        redirect('cards.php');
    }

    if ($action === 'toggle_active') {
        require_permission('cards.deactivate');
        $id = (int) ($_POST['id'] ?? 0);
        $active = (int) ($_POST['is_active'] ?? 1) === 1 ? 1 : 0;
        try {
            $stmt = $db->prepare('UPDATE rfid_cards SET is_active = :active WHERE id = :id');
            $stmt->execute([':active' => $active, ':id' => $id]);
            log_activity($active === 1 ? 'card.activate' : 'card.deactivate', 'rfid_card', (string) $id, 'Status kartu diubah menjadi ' . ($active === 1 ? 'aktif' : 'nonaktif'));
            flash('success', $active === 1 ? 'Kartu diaktifkan.' : 'Kartu dinonaktifkan.');
        } catch (PDOException $e) {
            error_log('card.toggle: ' . $e->getMessage());
            flash('error', 'Gagal mengubah status kartu.');
        }
        redirect('cards.php');
    }
}

// --- Daftar kartu ------------------------------------------------------------
$q = get_param('q');
$activeFilter = get_param('active');
[$page, $perPage, $offset] = pagination_params();

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(c.uid LIKE :search0 OR m.full_name LIKE :search1 OR m.member_code LIKE :search2)';
    $params[':search0'] = '%' . $q . '%';
$params[':search1'] = '%' . $q . '%';
$params[':search2'] = '%' . $q . '%';
}
if ($activeFilter === '1' || $activeFilter === '0') {
    $where[] = 'c.is_active = :active';
    $params[':active'] = (int) $activeFilter;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $db->prepare("SELECT COUNT(*) FROM rfid_cards c JOIN members m ON m.id = c.member_id $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$listStmt = $db->prepare(
    "SELECT c.*, m.member_code, m.full_name, m.status AS member_status
     FROM rfid_cards c JOIN members m ON m.id = c.member_id $whereSql
     ORDER BY c.created_at DESC LIMIT $perPage OFFSET $offset"
);
$listStmt->execute($params);
$cards = $listStmt->fetchAll();

// Daftar anggota aktif untuk dropdown
$activeMembers = $db->query("SELECT id, member_code, full_name FROM members ORDER BY full_name")->fetchAll();

// Data untuk form edit
$editCard = null;
if (isset($_GET['edit']) && has_permission('cards.edit')) {
    $stmt = $db->prepare('SELECT * FROM rfid_cards WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editCard = $stmt->fetch() ?: null;
}

require __DIR__ . '/includes/layout_header.php';
?>
<div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
  <?php if (has_permission('cards.create') || $editCard): ?>
  <div class="bg-white rounded-xl border border-gray-200 p-5 h-fit">
    <h2 class="font-semibold mb-4"><?= $editCard ? 'Edit Kartu' : 'Daftarkan Kartu RFID' ?></h2>
    <form method="post" action="cards.php" class="space-y-3 text-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $editCard ? 'update' : 'create' ?>">
      <?php if ($editCard): ?><input type="hidden" name="id" value="<?= e((string) $editCard['id']) ?>"><?php endif; ?>
      <div>
        <label class="block font-medium mb-1">Anggota *</label>
        <select name="member_id" required class="w-full border border-gray-300 rounded-lg px-3 py-2">
          <option value="">— Pilih anggota —</option>
          <?php foreach ($activeMembers as $m): ?>
            <option value="<?= e((string) $m['id']) ?>" <?= ($editCard && (int) $editCard['member_id'] === (int) $m['id']) ? 'selected' : '' ?>>
              <?= e($m['member_code'] . ' — ' . $m['full_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block font-medium mb-1">UID Kartu *</label>
        <input name="uid" required class="w-full border border-gray-300 rounded-lg px-3 py-2 font-mono uppercase"
               value="<?= e($editCard['uid'] ?? '') ?>" placeholder="mis. A1B2C3D4">
        <p class="text-xs text-gray-400 mt-1">Otomatis dinormalisasi (huruf besar, tanpa spasi/titik-dua). Harus unik.</p>
      </div>
      <div>
        <label class="block font-medium mb-1">Label (opsional)</label>
        <input name="label" class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($editCard['label'] ?? '') ?>" placeholder="mis. Kartu utama">
      </div>
      <div class="flex gap-2">
        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2 font-medium"><?= $editCard ? 'Simpan' : 'Daftarkan' ?></button>
        <?php if ($editCard): ?><a href="cards.php" class="px-4 py-2 border border-gray-300 rounded-lg">Batal</a><?php endif; ?>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <div class="<?= has_permission('cards.create') ? 'xl:col-span-2' : 'xl:col-span-3' ?> bg-white rounded-xl border border-gray-200">
    <div class="px-5 py-4 border-b border-gray-200">
      <form method="get" action="cards.php" class="flex flex-wrap gap-2">
        <input name="q" value="<?= e($q) ?>" placeholder="Cari UID / nama / kode anggota…"
               class="flex-1 min-w-[200px] border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <select name="active" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
          <option value="">Semua status</option>
          <option value="1" <?= $activeFilter === '1' ? 'selected' : '' ?>>Aktif</option>
          <option value="0" <?= $activeFilter === '0' ? 'selected' : '' ?>>Nonaktif</option>
        </select>
        <button type="submit" class="bg-gray-800 text-white rounded-lg px-4 py-2 text-sm">Cari</button>
        <?php if ($q !== '' || $activeFilter !== ''): ?><a href="cards.php" class="px-4 py-2 border border-gray-300 rounded-lg text-sm">Reset</a><?php endif; ?>
      </form>
    </div>
    <div class="table-responsive">
      <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-left">
          <tr>
            <th class="px-5 py-3 font-medium">UID</th>
            <th class="px-5 py-3 font-medium">Anggota</th>
            <th class="px-5 py-3 font-medium">Label</th>
            <th class="px-5 py-3 font-medium">Status</th>
            <th class="px-5 py-3 font-medium">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (!$cards): ?>
            <tr><td colspan="5" class="px-5 py-8 text-center text-gray-400">Tidak ada kartu ditemukan.</td></tr>
          <?php endif; ?>
          <?php foreach ($cards as $c): ?>
            <tr>
              <td class="px-5 py-3 font-mono font-medium"><?= e($c['uid']) ?></td>
              <td class="px-5 py-3">
                <div><?= e($c['full_name']) ?></div>
                <div class="text-xs text-gray-400"><?= e($c['member_code']) ?><?php if ($c['member_status'] !== 'active'): ?> · <span class="text-red-500">anggota nonaktif</span><?php endif; ?></div>
              </td>
              <td class="px-5 py-3"><?= e($c['label'] ?? '-') ?></td>
              <td class="px-5 py-3">
                <?php if ((int) $c['is_active'] === 1): ?><span class="badge badge-green">Aktif</span><?php else: ?><span class="badge badge-red">Nonaktif</span><?php endif; ?>
              </td>
              <td class="px-5 py-3 whitespace-nowrap">
                <?php if (has_permission('cards.edit')): ?>
                  <a href="cards.php?edit=<?= e((string) $c['id']) ?>" class="text-blue-600 hover:underline">Edit</a>
                <?php endif; ?>
                <?php if (has_permission('cards.deactivate')): ?>
                  <form method="post" action="cards.php" class="inline" data-confirm="<?= (int) $c['is_active'] === 1 ? 'Nonaktifkan kartu ini?' : 'Aktifkan kartu ini?' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="id" value="<?= e((string) $c['id']) ?>">
                    <input type="hidden" name="is_active" value="<?= (int) $c['is_active'] === 1 ? '0' : '1' ?>">
                    <button type="submit" class="text-red-600 hover:underline ml-2"><?= (int) $c['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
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
