<?php
/**
 * Absensi Lite — Manajemen Perangkat Absensi
 * Setiap perangkat punya Kode perangkat + Kunci perangkat.
 * Kunci disimpan sebagai hash; token mentah HANYA ditampilkan sekali.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/validation.php';

require_permission('devices.view');

$pageTitle = 'Perangkat Absensi';
$activeMenu = 'devices';
$db = get_db();

// --- Aksi POST ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    validate_form_input('devices.php');
    $action = post_param('action');

    if ($action === 'create') {
        require_permission('devices.create');
        $name = post_param('name');
        if ($name === '') {
            flash('error', 'Nama perangkat wajib diisi.');
        } else {
            try {
                $deviceId = generate_device_id();
                $token = generate_device_token();
                $stmt = $db->prepare(
                    'INSERT INTO devices (device_id, name, token_hash, is_active, created_by)
                     VALUES (:did, :name, :hash, 1, :by)'
                );
                $stmt->execute([
                    ':did' => $deviceId, ':name' => $name,
                    ':hash' => password_hash($token, PASSWORD_DEFAULT),
                    ':by' => current_user()['id'],
                ]);
                $newId = (int) $db->lastInsertId();
                log_activity('device.create', 'device', (string) $newId, 'Registrasi perangkat ' . $deviceId . ' (' . $name . ')');
                // Kunci mentah hanya disimpan di session untuk ditampilkan sekali.
                $_SESSION['new_device_token'] = ['device_id' => $deviceId, 'token' => $token];
                flash('success', 'Perangkat berhasil didaftarkan. Salin kunci sekarang!');
            } catch (PDOException $e) {
                error_log('device.create: ' . $e->getMessage());
                flash('error', 'Gagal mendaftarkan perangkat. Silakan coba lagi.');
            }
        }
        redirect('devices.php');
    }

    if ($action === 'update') {
        require_permission('devices.edit');
        $id = (int) ($_POST['id'] ?? 0);
        $name = post_param('name');
        if ($id <= 0 || $name === '') {
            flash('error', 'Data perangkat tidak valid.');
        } else {
            try {
                $stmt = $db->prepare('UPDATE devices SET name = :name WHERE id = :id');
                $stmt->execute([':name' => $name, ':id' => $id]);
                log_activity('device.update', 'device', (string) $id, 'Mengubah nama perangkat menjadi ' . $name);
                flash('success', 'Perangkat berhasil diperbarui.');
            } catch (PDOException $e) {
                error_log('device.update: ' . $e->getMessage());
                flash('error', 'Gagal memperbarui perangkat.');
            }
        }
        redirect('devices.php');
    }

    if ($action === 'toggle_active') {
        require_permission('devices.deactivate');
        $id = (int) ($_POST['id'] ?? 0);
        $active = (int) ($_POST['is_active'] ?? 1) === 1 ? 1 : 0;
        try {
            $stmt = $db->prepare('UPDATE devices SET is_active = :active WHERE id = :id');
            $stmt->execute([':active' => $active, ':id' => $id]);
            log_activity($active === 1 ? 'device.activate' : 'device.deactivate', 'device', (string) $id, 'Status perangkat diubah menjadi ' . ($active === 1 ? 'aktif' : 'nonaktif'));
            flash('success', $active === 1 ? 'Perangkat diaktifkan.' : 'Perangkat dinonaktifkan. Transaksi dari perangkat ini akan ditolak.');
        } catch (PDOException $e) {
            error_log('device.toggle: ' . $e->getMessage());
            flash('error', 'Gagal mengubah status perangkat.');
        }
        redirect('devices.php');
    }

    if ($action === 'reset_token') {
        require_permission('devices.edit');
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $stmt = $db->prepare('SELECT device_id FROM devices WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch();
            if (!$row) {
                flash('error', 'Perangkat tidak ditemukan.');
            } else {
                $token = generate_device_token();
                $upd = $db->prepare('UPDATE devices SET token_hash = :hash WHERE id = :id');
                $upd->execute([':hash' => password_hash($token, PASSWORD_DEFAULT), ':id' => $id]);
                log_activity('device.reset_token', 'device', (string) $id, 'Reset kunci perangkat ' . $row['device_id']);
                $_SESSION['new_device_token'] = ['device_id' => $row['device_id'], 'token' => $token];
                flash('success', 'Kunci baru dibuat. Salin kunci sekarang!');
            }
        } catch (PDOException $e) {
            error_log('device.reset_token: ' . $e->getMessage());
            flash('error', 'Gagal mereset kunci perangkat.');
        }
        redirect('devices.php');
    }
}

// --- Daftar perangkat --------------------------------------------------------
$q = get_param('q');
$statusFilter = get_param('status');
[$page, $perPage, $offset] = pagination_params();

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(device_id LIKE :search0 OR name LIKE :search1)';
    $params[':search0'] = '%' . $q . '%';
$params[':search1'] = '%' . $q . '%';
}
if (in_array($statusFilter, ['online','offline'], true)) {
    $where[] = 'is_active=1';
    $cutoff = date('Y-m-d H:i:s', time() - DEVICE_OFFLINE_AFTER);
    $where[] = $statusFilter === 'online' ? 'last_seen_at >= :cutoff' : '(last_seen_at IS NULL OR last_seen_at < :cutoff)';
    $params[':cutoff'] = $cutoff;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $db->prepare("SELECT COUNT(*) FROM devices $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$listStmt = $db->prepare(
    "SELECT * FROM devices $whereSql ORDER BY created_at DESC LIMIT $perPage OFFSET $offset"
);
$listStmt->execute($params);
$devices = $listStmt->fetchAll();

$editDevice = null;
if (isset($_GET['edit']) && has_permission('devices.edit')) {
    $stmt = $db->prepare('SELECT * FROM devices WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editDevice = $stmt->fetch() ?: null;
}

header('Cache-Control: no-store');
$newToken = $_SESSION['new_device_token'] ?? null;
unset($_SESSION['new_device_token']);

require __DIR__ . '/includes/layout_header.php';
?>
<?php if ($newToken): ?>
  <div class="mb-4 bg-yellow-50 border border-yellow-300 rounded-xl p-5">
    <h2 class="font-semibold text-yellow-900">Kunci Perangkat Baru — Salin Sekarang!</h2>
    <p class="text-sm text-yellow-800 mt-1">
      Kunci ini <strong>hanya ditampilkan sekali</strong> dan tidak dapat dilihat kembali.
      Simpan dan berikan kode serta kunci ini kepada petugas pemasangan perangkat:
    </p>
    <div class="mt-3 space-y-2 text-sm">
      <div class="flex flex-wrap items-center gap-2">
        <span class="font-medium w-28">Kode perangkat:</span>
        <code class="bg-white border border-yellow-200 rounded px-2 py-1 font-mono"><?= e($newToken['device_id']) ?></code>
        <button type="button" data-copy="<?= e($newToken['device_id']) ?>" class="text-blue-600 hover:underline">Salin</button>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <span class="font-medium w-28">Kunci:</span>
        <code class="bg-white border border-yellow-200 rounded px-2 py-1 font-mono break-all"><?= e($newToken['token']) ?></code>
        <button type="button" data-copy="<?= e($newToken['token']) ?>" class="text-blue-600 hover:underline">Salin</button>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
  <?php if (has_permission('devices.create') || $editDevice): ?>
  <div class="bg-white rounded-xl border border-gray-200 p-5 h-fit">
    <h2 class="font-semibold mb-4"><?= $editDevice ? 'Edit Perangkat' : 'Daftarkan Perangkat' ?></h2>
    <form method="post" action="devices.php" class="space-y-3 text-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $editDevice ? 'update' : 'create' ?>">
      <?php if ($editDevice): ?><input type="hidden" name="id" value="<?= e((string) $editDevice['id']) ?>"><?php endif; ?>
      <div>
        <label class="block font-medium mb-1">Nama Perangkat *</label>
        <input name="name" required class="w-full border border-gray-300 rounded-lg px-3 py-2"
               value="<?= e($editDevice['name'] ?? '') ?>" placeholder="mis. Gerbang Utama">
      </div>
      <?php if (!$editDevice): ?>
        <p class="text-xs text-gray-400">Kode perangkat &amp; Kunci dibuat otomatis dan aman. Kunci hanya ditampilkan sekali setelah disimpan.</p>
      <?php else: ?>
        <p class="text-xs text-gray-400">Kode perangkat: <span class="font-mono"><?= e($editDevice['device_id']) ?></span></p>
      <?php endif; ?>
      <div class="flex gap-2">
        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2 font-medium"><?= $editDevice ? 'Simpan' : 'Daftarkan' ?></button>
        <?php if ($editDevice): ?><a href="devices.php" class="px-4 py-2 border border-gray-300 rounded-lg">Batal</a><?php endif; ?>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <div class="<?= has_permission('devices.create') ? 'xl:col-span-2' : 'xl:col-span-3' ?> bg-white rounded-xl border border-gray-200">
    <div class="px-5 py-4 border-b border-gray-200 flex flex-wrap gap-2 items-center justify-between">
      <form method="get" action="devices.php" class="flex flex-wrap gap-2 flex-1">
        <input name="q" value="<?= e($q) ?>" placeholder="Cari Kode perangkat / nama…"
               class="flex-1 min-w-[200px] border border-gray-300 rounded-lg px-3 py-2 text-sm">
        <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm">
          <option value="">Semua status</option>
          <option value="online" <?= $statusFilter === 'online' ? 'selected' : '' ?>>Terhubung</option>
          <option value="offline" <?= $statusFilter === 'offline' ? 'selected' : '' ?>>Tidak terhubung</option>
        </select>
        <button type="submit" class="bg-gray-800 text-white rounded-lg px-4 py-2 text-sm">Cari</button>
      </form>
      <span class="text-xs text-gray-400">Tidak terhubung jika tidak mengirim kabar selama &gt; <?= e((string) DEVICE_OFFLINE_AFTER) ?> detik</span>
    </div>
    <div class="table-responsive">
      <table class="min-w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-left">
          <tr>
            <th class="px-5 py-3 font-medium">Perangkat</th>
            <th class="px-5 py-3 font-medium">Status</th>
            <th class="px-5 py-3 font-medium">Terakhir Terhubung</th>
            <th class="px-5 py-3 font-medium">Versi perangkat</th>
            <th class="px-5 py-3 font-medium">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (!$devices): ?>
            <tr><td colspan="5" class="px-5 py-8 text-center text-gray-400">Tidak ada perangkat ditemukan.</td></tr>
          <?php endif; ?>
          <?php foreach ($devices as $d): ?>
            <?php $status = (int) $d['is_active'] !== 1 ? 'nonaktif' : device_status($d['last_seen_at']); ?>
            <tr>
              <td class="px-5 py-3">
                <div class="font-medium"><?= e($d['name']) ?></div>
                <div class="text-xs text-gray-400 font-mono"><?= e($d['device_id']) ?></div>
              </td>
              <td class="px-5 py-3">
                <span class="dot <?= $status === 'online' ? 'dot-online' : 'dot-offline' ?>"></span>
                <span class="badge <?= $status === 'online' ? 'badge-green' : ($status === 'nonaktif' ? 'badge-red' : 'badge-gray') ?> ml-1"><?= e(['online'=>'Terhubung','offline'=>'Tidak terhubung','nonaktif'=>'Nonaktif'][$status]) ?></span>
              </td>
              <td class="px-5 py-3">
                <div><?= e(format_datetime($d['last_seen_at'])) ?></div>
                <div class="text-xs text-gray-400"><?= e(time_ago($d['last_seen_at'])) ?></div>
              </td>
              <td class="px-5 py-3"><?= e($d['firmware_version'] ?? '-') ?></td>
              <td class="px-5 py-3 whitespace-nowrap">
                <?php if (has_permission('devices.edit')): ?>
                  <a href="devices.php?edit=<?= e((string) $d['id']) ?>" class="text-blue-600 hover:underline">Edit</a>
                  <form method="post" action="devices.php" class="inline" data-confirm="Buat kunci baru untuk perangkat ini? Kunci lama akan berhenti berfungsi.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_token">
                    <input type="hidden" name="id" value="<?= e((string) $d['id']) ?>">
                    <button type="submit" class="text-yellow-700 hover:underline ml-2">Ganti Kunci</button>
                  </form>
                <?php endif; ?>
                <?php if (has_permission('devices.deactivate')): ?>
                  <form method="post" action="devices.php" class="inline" data-confirm="<?= (int) $d['is_active'] === 1 ? 'Nonaktifkan perangkat ini?' : 'Aktifkan perangkat ini?' ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="id" value="<?= e((string) $d['id']) ?>">
                    <input type="hidden" name="is_active" value="<?= (int) $d['is_active'] === 1 ? '0' : '1' ?>">
                    <button type="submit" class="text-red-600 hover:underline ml-2"><?= (int) $d['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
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
