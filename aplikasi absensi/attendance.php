<?php
/**
 * Absensi Lite — Riwayat Absensi
 * Menampilkan semua transaksi dari ESP32 (berhasil & gagal).
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/validation.php';

require_permission('attendance.view');

$pageTitle = 'Riwayat Absensi';
$activeMenu = 'attendance';
$db = get_db();

$dateFrom = get_param('date_from');
$dateTo = get_param('date_to');
$q = get_param('q');
$statusFilter = get_param('status');
$typeFilter = get_param('type');
$deviceFilter = get_param('device_id');
[$page, $perPage, $offset] = pagination_params();

validate_date_filters($dateFrom, $dateTo);

$where = [];
$params = [];
if ($dateFrom !== '') {
    $where[] = 'a.server_time >= :from';
    $params[':from'] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'a.server_time < :to';
    $params[':to'] = date('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00';
}
if ($q !== '') {
    $where[] = '(m.full_name LIKE :search0 OR m.member_code LIKE :search1 OR a.uid LIKE :search2)';
    $params[':search0'] = '%' . $q . '%';
$params[':search1'] = '%' . $q . '%';
$params[':search2'] = '%' . $q . '%';
}
if ($statusFilter !== '') {
    $where[] = 'a.status = :status';
    $params[':status'] = $statusFilter;
}
if (in_array($typeFilter, ['check_in', 'check_out'], true)) {
    $where[] = 'a.attendance_type = :type';
    $params[':type'] = $typeFilter;
}
if ($deviceFilter !== '') {
    $where[] = 'a.device_id = :device';
    $params[':device'] = (int) $deviceFilter;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $db->prepare(
    "SELECT COUNT(*) FROM attendance_records a
     LEFT JOIN members m ON m.id = a.member_id $whereSql"
);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$listStmt = $db->prepare(
    "SELECT a.*, m.full_name, m.member_code, d.name AS device_name, d.device_id AS device_code
     FROM attendance_records a
     LEFT JOIN members m ON m.id = a.member_id
     JOIN devices d ON d.id = a.device_id
     $whereSql ORDER BY a.server_time DESC, a.id DESC LIMIT $perPage OFFSET $offset"
);
$listStmt->execute($params);
$records = $listStmt->fetchAll();

$deviceList = $db->query('SELECT id, name, device_id FROM devices ORDER BY name')->fetchAll();

$statusLabels = [
    'success' => 'Berhasil', 'duplicate' => 'Duplikat', 'unknown_card' => 'Kartu tidak dikenal',
    'inactive_card' => 'Kartu nonaktif', 'inactive_member' => 'Anggota nonaktif',
    'inactive_device' => 'Perangkat nonaktif', 'outside_window' => 'Di luar jam',
    'already_checked_in' => 'Sudah check-in', 'already_checked_out' => 'Sudah check-out',
    'invalid' => 'Tidak valid',
];

require __DIR__ . '/includes/layout_header.php';
?>
<div class="bg-white rounded-xl border border-gray-200">
  <div class="px-5 py-4 border-b border-gray-200">
    <form method="get" action="attendance.php" class="flex flex-wrap gap-2 text-sm">
      <input name="q" value="<?= e($q) ?>" placeholder="Cari nama / kode / UID…"
             class="border border-gray-300 rounded-lg px-3 py-2 min-w-[180px]">
      <input name="date_from" type="date" value="<?= e($dateFrom) ?>" class="border border-gray-300 rounded-lg px-3 py-2">
      <input name="date_to" type="date" value="<?= e($dateTo) ?>" class="border border-gray-300 rounded-lg px-3 py-2">
      <select name="type" class="border border-gray-300 rounded-lg px-3 py-2">
        <option value="">Semua tipe</option>
        <option value="check_in" <?= $typeFilter === 'check_in' ? 'selected' : '' ?>>Check-in</option>
        <option value="check_out" <?= $typeFilter === 'check_out' ? 'selected' : '' ?>>Check-out</option>
      </select>
      <select name="status" class="border border-gray-300 rounded-lg px-3 py-2">
        <option value="">Semua status</option>
        <?php foreach ($statusLabels as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="device_id" class="border border-gray-300 rounded-lg px-3 py-2">
        <option value="">Semua perangkat</option>
        <?php foreach ($deviceList as $d): ?>
          <option value="<?= e((string) $d['id']) ?>" <?= $deviceFilter === (string) $d['id'] ? 'selected' : '' ?>><?= e($d['name'] . ' (' . $d['device_id'] . ')') ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="bg-gray-800 text-white rounded-lg px-4 py-2">Terapkan</button>
      <?php if ($q !== '' || $dateFrom !== '' || $dateTo !== '' || $statusFilter !== '' || $typeFilter !== '' || $deviceFilter !== ''): ?>
        <a href="attendance.php" class="px-4 py-2 border border-gray-300 rounded-lg">Reset</a>
      <?php endif; ?>
    </form>
  </div>
  <div class="table-responsive">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-gray-500 text-left">
        <tr>
          <th class="px-5 py-3 font-medium">Waktu (Server)</th>
          <th class="px-5 py-3 font-medium">Anggota</th>
          <th class="px-5 py-3 font-medium">UID</th>
          <th class="px-5 py-3 font-medium">Perangkat</th>
          <th class="px-5 py-3 font-medium">Tipe</th>
          <th class="px-5 py-3 font-medium">Status</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-100">
        <?php if (!$records): ?>
          <tr><td colspan="6" class="px-5 py-8 text-center text-gray-400">Tidak ada data absensi untuk filter ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($records as $r): ?>
          <tr>
            <td class="px-5 py-3 whitespace-nowrap"><?= e(format_datetime($r['server_time'])) ?></td>
            <td class="px-5 py-3">
              <?php if ($r['full_name']): ?>
                <div><?= e($r['full_name']) ?></div>
                <div class="text-xs text-gray-400"><?= e($r['member_code']) ?></div>
              <?php else: ?>
                <span class="text-gray-400">—</span>
              <?php endif; ?>
            </td>
            <td class="px-5 py-3 font-mono"><?= e($r['uid']) ?></td>
            <td class="px-5 py-3"><?= e($r['device_name']) ?></td>
            <td class="px-5 py-3">
              <?php if ($r['attendance_type'] === 'check_in'): ?><span class="badge badge-blue">Check-in</span>
              <?php elseif ($r['attendance_type'] === 'check_out'): ?><span class="badge badge-green">Check-out</span>
              <?php else: ?><span class="badge badge-gray">—</span><?php endif; ?>
              <?php if ((int) $r['is_late'] === 1): ?><span class="badge badge-yellow">Terlambat</span><?php endif; ?>
            </td>
            <td class="px-5 py-3">
              <?php if ($r['status'] === 'success'): ?><span class="badge badge-green">Berhasil</span>
              <?php else: ?><span class="badge badge-red"><?= e($statusLabels[$r['status']] ?? $r['status']) ?></span><?php endif; ?>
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
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
