<?php
/**
 * Absensi Lite — Laporan & Rekap Absensi
 * Filter tanggal + anggota, rekap per anggota, ekspor CSV.
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/validation.php';

require_permission('reports.view');

$pageTitle = 'Laporan Absensi';
$activeMenu = 'reports';
$db = get_db();

$dateFrom = get_param('date_from') ?: date('Y-m-01');
$dateTo = get_param('date_to') ?: date('Y-m-d');
$q = get_param('q');
$department = get_param('department');
$export = get_param('export');

validate_date_filters($dateFrom, $dateTo);

$where = ['a.server_time >= :from', 'a.server_time < :to', "a.status = 'success'"];
$params = [':from' => $dateFrom . ' 00:00:00', ':to' => date('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00'];
if ($q !== '') {
    $where[] = '(m.full_name LIKE :search0 OR m.member_code LIKE :search1)';
    $params[':search0'] = '%' . $q . '%';
$params[':search1'] = '%' . $q . '%';
}
if ($department !== '') {
    $where[] = 'm.department = :dept';
    $params[':dept'] = $department;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

[$page, $perPage, $offset] = pagination_params(25);
$countStmt = $db->prepare("SELECT COUNT(DISTINCT m.id) FROM attendance_records a JOIN members m ON m.id=a.member_id $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
// Rekap per anggota
$recapStmt = $db->prepare(
    "SELECT m.id, m.member_code, m.full_name, m.department,
       SUM(CASE WHEN a.attendance_type = 'check_in' THEN 1 ELSE 0 END) AS total_check_in,
       SUM(CASE WHEN a.attendance_type = 'check_out' THEN 1 ELSE 0 END) AS total_check_out,
       SUM(CASE WHEN a.is_late = 1 THEN 1 ELSE 0 END) AS total_late,
       COUNT(DISTINCT DATE(a.server_time)) AS present_days
     FROM attendance_records a
     JOIN members m ON m.id = a.member_id
     $whereSql
     GROUP BY m.id, m.member_code, m.full_name, m.department
     ORDER BY m.full_name ASC LIMIT $perPage OFFSET $offset"
);
$recap = [];
if ($export !== 'csv') { $recapStmt->execute($params); $recap = $recapStmt->fetchAll(); }

$departments = $db->query("SELECT DISTINCT department FROM members WHERE department IS NOT NULL AND department <> '' ORDER BY department")->fetchAll(PDO::FETCH_COLUMN);

// --- Ekspor CSV ---------------------------------------------------------------
if ($export === 'csv') {
    require_permission('reports.export');
    $detailStmt = $db->prepare(
        "SELECT a.server_time, m.member_code, m.full_name, m.department, a.uid,
                a.attendance_type, a.is_late, d.name AS device_name
         FROM attendance_records a
         JOIN members m ON m.id = a.member_id
         JOIN devices d ON d.id = a.device_id
         $whereSql
         ORDER BY a.server_time ASC, m.full_name ASC"
    );
    log_activity('reports.export', 'attendance_records', null, 'Ekspor CSV ' . $dateFrom . ' s.d. ' . $dateTo);
    $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    $detailStmt->execute($params);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="laporan-absensi-' . $dateFrom . '-sd-' . $dateTo . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Waktu Server', 'Kode Anggota', 'Nama', 'Departemen', 'UID', 'Tipe', 'Terlambat', 'Perangkat']);
    while ($row = $detailStmt->fetch()) {
        fputcsv($out, array_map('csv_safe', [
            $row['server_time'], $row['member_code'], $row['full_name'], $row['department'] ?? '',
            $row['uid'], $row['attendance_type'] === 'check_in' ? 'Check-in' : 'Check-out',
            (int) $row['is_late'] === 1 ? 'Ya' : 'Tidak', $row['device_name'],
        ]));
    }
    fclose($out);
    exit;
}

require __DIR__ . '/includes/layout_header.php';
?>
<div class="bg-white rounded-xl border border-gray-200 mb-4">
  <div class="px-5 py-4 border-b border-gray-200">
    <form method="get" action="reports.php" class="flex flex-wrap gap-2 text-sm">
      <input name="date_from" type="date" value="<?= e($dateFrom) ?>" class="border border-gray-300 rounded-lg px-3 py-2">
      <input name="date_to" type="date" value="<?= e($dateTo) ?>" class="border border-gray-300 rounded-lg px-3 py-2">
      <input name="q" value="<?= e($q) ?>" placeholder="Cari nama / kode anggota…"
             class="border border-gray-300 rounded-lg px-3 py-2 min-w-[180px]">
      <select name="department" class="border border-gray-300 rounded-lg px-3 py-2">
        <option value="">Semua departemen</option>
        <?php foreach ($departments as $dept): ?>
          <option value="<?= e($dept) ?>" <?= $department === $dept ? 'selected' : '' ?>><?= e($dept) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="bg-gray-800 text-white rounded-lg px-4 py-2">Tampilkan</button>
      <?php if (has_permission('reports.export')): ?>
        <a href="reports.php?<?= e(http_build_query(['date_from' => $dateFrom, 'date_to' => $dateTo, 'q' => $q, 'department' => $department, 'export' => 'csv'])) ?>"
           class="bg-green-600 hover:bg-green-700 text-white rounded-lg px-4 py-2">Ekspor CSV</a>
      <?php endif; ?>
    </form>
  </div>
  <div class="table-responsive">
    <table class="min-w-full text-sm">
      <thead class="bg-gray-50 text-gray-500 text-left">
        <tr>
          <th class="px-5 py-3 font-medium">Kode</th>
          <th class="px-5 py-3 font-medium">Nama</th>
          <th class="px-5 py-3 font-medium">Departemen</th>
          <th class="px-5 py-3 font-medium">Check-in</th>
          <th class="px-5 py-3 font-medium">Check-out</th>
          <th class="px-5 py-3 font-medium">Terlambat</th>
          <th class="px-5 py-3 font-medium">Hari Hadir</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-100">
        <?php if (!$recap): ?>
          <tr><td colspan="7" class="px-5 py-8 text-center text-gray-400">Tidak ada data pada periode ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($recap as $r): ?>
          <tr>
            <td class="px-5 py-3 font-medium whitespace-nowrap"><?= e($r['member_code']) ?></td>
            <td class="px-5 py-3"><?= e($r['full_name']) ?></td>
            <td class="px-5 py-3"><?= e($r['department'] ?? '-') ?></td>
            <td class="px-5 py-3"><?= e((string) $r['total_check_in']) ?></td>
            <td class="px-5 py-3"><?= e((string) $r['total_check_out']) ?></td>
            <td class="px-5 py-3"><?= e((string) $r['total_late']) ?></td>
            <td class="px-5 py-3"><?= e((string) $r['present_days']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<div class="flex gap-3 my-3 text-sm">
  <span><?= e((string) $total) ?> anggota · Halaman <?= e((string) $page) ?>/<?= e((string) $totalPages) ?></span>
  <?php if ($page > 1): ?><a class="text-blue-600" href="<?= e(page_url($page-1)) ?>">Sebelumnya</a><?php endif; ?>
  <?php if ($page < $totalPages): ?><a class="text-blue-600" href="<?= e(page_url($page+1)) ?>">Berikutnya</a><?php endif; ?>
</div>
<p class="text-xs text-gray-400">Periode: <?= e(format_date($dateFrom)) ?> s.d. <?= e(format_date($dateTo)) ?> · Rekap hanya menghitung transaksi berhasil.</p>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
