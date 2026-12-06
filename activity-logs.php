<?php
/**
 * Absensi Lite — Log Aktivitas (audit log)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/validation.php';

require_permission('logs.view');

$pageTitle = 'Log Aktivitas';
$activeMenu = 'logs';
$db = get_db();

$actionFilter = get_param('action');
$dateFrom = get_param('date_from');
$dateTo = get_param('date_to');
[$page, $perPage, $offset] = pagination_params();

validate_date_filters($dateFrom, $dateTo);

$where = [];
$params = [];
if ($actionFilter !== '') {
    $where[] = 'l.action = :action';
    $params[':action'] = $actionFilter;
}
if ($dateFrom !== '') {
    $where[] = 'l.created_at >= :from';
    $params[':from'] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'l.created_at < :to';
    $params[':to'] = date('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00';
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $db->prepare("SELECT COUNT(*) FROM activity_logs l $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$listStmt = $db->prepare(
    "SELECT l.*, u.name AS user_name, u.username
     FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
     $whereSql ORDER BY l.created_at DESC, l.id DESC LIMIT $perPage OFFSET $offset"
);
$listStmt->execute($params);
$logs = $listStmt->fetchAll();

$actions = $db->query('SELECT DISTINCT action FROM activity_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

require __DIR__ . '/includes/layout_header.php';
?>
<div class="bg-white rounded-xl border border-gray-200">
  <div class="px-5 py-4 border-b border-gray-200">
    <form method="get" action="activity-logs.php" class="flex flex-wrap gap-2 text-sm">
      <select name="action" class="border border-gray-300 rounded-lg px-3 py-2">
        <option value="">Semua aktivitas</option>
        <?php foreach ($actions as $a): ?>
          <option value="<?= e($a) ?>" <?= $actionFilter === $a ? 'selected' : '' ?>><?= e(activity_action_label($a)) ?></option>
        <?php endforeach; ?>
      </select>
      <input name="date_from" type="date" value="<?= e($dateFrom) ?>" class="border border-gray-300 rounded-lg px-3 py-2">
      <input name="date_to" type="date" value="<?= e($dateTo) ?>" class="border border-gray-300 rounded-lg px-3 py-2">
      <button type="submit" class="bg-gray-800 text-white rounded-lg px-4 py-2">Terapkan</button>
      <?php if ($actionFilter !== '' || $dateFrom !== '' || $dateTo !== ''): ?>
        <a href="activity-logs.php" class="px-4 py-2 border border-gray-300 rounded-lg">Reset</a>
      <?php endif; ?>
    </form>
  </div>
  <div class="table-responsive">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-gray-500 text-left">
        <tr>
          <th class="px-5 py-3 font-medium">Waktu</th>
          <th class="px-5 py-3 font-medium">Pengguna</th>
          <th class="px-5 py-3 font-medium">Aktivitas</th>
          <th class="px-5 py-3 font-medium">Deskripsi</th>
          <th class="px-5 py-3 font-medium">IP</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-100">
        <?php if (!$logs): ?>
          <tr><td colspan="5" class="px-5 py-8 text-center text-gray-400">Tidak ada log untuk filter ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($logs as $l): ?>
          <tr>
            <td class="px-5 py-3 whitespace-nowrap"><?= e(format_datetime($l['created_at'])) ?></td>
            <td class="px-5 py-3"><?= e($l['user_name'] ?? 'Sistem') ?></td>
            <td class="px-5 py-3"><span class="badge badge-gray"><?= e(activity_action_label($l['action'])) ?></span></td>
            <td class="px-5 py-3"><?= e($l['description'] ?? '-') ?></td>
            <td class="px-5 py-3 text-gray-500"><?= e($l['ip_address'] ?? '-') ?></td>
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
