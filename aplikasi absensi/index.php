<?php
/**
 * Absensi Lite — Dashboard
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

require_login();
if (current_role() === 'anggota') { redirect('personal.php'); }
require_permission('members.view');

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';

$db = get_db();

// --- Statistik ---------------------------------------------------------------
$totalMembers = (int) $db->query("SELECT COUNT(*) FROM members WHERE status = 'active'")->fetchColumn();
$totalCards = (int) $db->query('SELECT COUNT(*) FROM rfid_cards WHERE is_active = 1')->fetchColumn();

$devices = $db->query(
    'SELECT id, device_id, name, is_active, last_seen_at, last_ip FROM devices ORDER BY name'
)->fetchAll();
$onlineCount = 0;
$offlineCount = 0;
foreach ($devices as $d) {
    if ((int) $d['is_active'] !== 1) {
        continue;
    }
    if (device_status($d['last_seen_at']) === 'online') {
        $onlineCount++;
    } else {
        $offlineCount++;
    }
}

$today = date('Y-m-d');
$stmt = $db->prepare(
    "SELECT
       SUM(CASE WHEN status = 'success' AND attendance_type = 'check_in' THEN 1 ELSE 0 END) AS check_ins,
       SUM(CASE WHEN status = 'success' AND attendance_type = 'check_out' THEN 1 ELSE 0 END) AS check_outs,
       SUM(CASE WHEN status = 'success' AND is_late = 1 THEN 1 ELSE 0 END) AS late,
       SUM(CASE WHEN status <> 'success' THEN 1 ELSE 0 END) AS failed
     FROM attendance_records WHERE server_time >= :today AND server_time < :tomorrow"
);
$stmt->execute([':today' => $today . ' 00:00:00', ':tomorrow' => date('Y-m-d', strtotime('+1 day')) . ' 00:00:00']);
$todayStats = $stmt->fetch() ?: ['check_ins' => 0, 'check_outs' => 0, 'late' => 0, 'failed' => 0];

$recent = $db->query(
    'SELECT a.id, a.server_time, a.status, a.attendance_type, a.is_late, a.uid,
            m.full_name, d.name AS device_name
     FROM attendance_records a
     LEFT JOIN members m ON m.id = a.member_id
     LEFT JOIN devices d ON d.id = a.device_id
     ORDER BY a.server_time DESC, a.id DESC LIMIT 10'
)->fetchAll();

require __DIR__ . '/includes/layout_header.php';
?>
<div data-autorefresh="30000">
  <!-- Kartu statistik -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-gray-200 p-5">
      <div class="text-sm text-gray-500">Anggota Aktif</div>
      <div class="text-3xl font-bold mt-1"><?= e((string) $totalMembers) ?></div>
      <div class="text-xs text-gray-400 mt-1"><?= e((string) $totalCards) ?> kartu RFID aktif</div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 p-5">
      <div class="text-sm text-gray-500">Perangkat Online</div>
      <div class="text-3xl font-bold mt-1 text-green-600"><?= e((string) $onlineCount) ?></div>
      <div class="text-xs text-gray-400 mt-1"><?= e((string) $offlineCount) ?> offline</div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 p-5">
      <div class="text-sm text-gray-500">Check-in Hari Ini</div>
      <div class="text-3xl font-bold mt-1"><?= e((string) ($todayStats['check_ins'] ?? 0)) ?></div>
      <div class="text-xs text-gray-400 mt-1"><?= e((string) ($todayStats['late'] ?? 0)) ?> terlambat</div>
    </div>
    <div class="bg-white rounded-xl border border-gray-200 p-5">
      <div class="text-sm text-gray-500">Check-out Hari Ini</div>
      <div class="text-3xl font-bold mt-1"><?= e((string) ($todayStats['check_outs'] ?? 0)) ?></div>
      <div class="text-xs text-gray-400 mt-1"><?= e((string) ($todayStats['failed'] ?? 0)) ?> transaksi gagal</div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <!-- Aktivitas terbaru -->
    <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200">
      <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
        <h2 class="font-semibold">Aktivitas Absensi Terbaru</h2>
        <a href="attendance.php" class="text-sm text-blue-600 hover:underline">Lihat semua</a>
      </div>
      <div class="table-responsive">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-50 text-gray-500 text-left">
            <tr>
              <th class="px-5 py-3 font-medium">Waktu</th>
              <th class="px-5 py-3 font-medium">Anggota</th>
              <th class="px-5 py-3 font-medium">Tipe</th>
              <th class="px-5 py-3 font-medium">Status</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <?php if (!$recent): ?>
              <tr><td colspan="4" class="px-5 py-8 text-center text-gray-400">Belum ada aktivitas absensi.</td></tr>
            <?php endif; ?>
            <?php foreach ($recent as $r): ?>
              <tr>
                <td class="px-5 py-3 whitespace-nowrap"><?= e(format_datetime($r['server_time'])) ?></td>
                <td class="px-5 py-3"><?= e($r['full_name'] ?? '—') ?></td>
                <td class="px-5 py-3">
                  <?php if ($r['attendance_type'] === 'check_in'): ?>
                    <span class="badge badge-blue">Check-in</span>
                  <?php elseif ($r['attendance_type'] === 'check_out'): ?>
                    <span class="badge badge-green">Check-out</span>
                  <?php else: ?>
                    <span class="badge badge-gray">—</span>
                  <?php endif; ?>
                  <?php if ((int) $r['is_late'] === 1): ?><span class="badge badge-yellow">Terlambat</span><?php endif; ?>
                </td>
                <td class="px-5 py-3">
                  <?php if ($r['status'] === 'success'): ?>
                    <span class="badge badge-green">Berhasil</span>
                  <?php else: ?>
                    <span class="badge badge-red"><?= e($r['status']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Status perangkat -->
    <div class="bg-white rounded-xl border border-gray-200">
      <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
        <h2 class="font-semibold">Status Perangkat</h2>
        <a href="devices.php" class="text-sm text-blue-600 hover:underline">Kelola</a>
      </div>
      <div class="divide-y divide-gray-100">
        <?php if (!$devices): ?>
          <div class="px-5 py-8 text-center text-gray-400 text-sm">Belum ada perangkat terdaftar.</div>
        <?php endif; ?>
        <?php foreach ($devices as $d): ?>
          <?php $status = (int) $d['is_active'] !== 1 ? 'nonaktif' : device_status($d['last_seen_at']); ?>
          <div class="px-5 py-3 flex items-center gap-3">
            <span class="dot <?= $status === 'online' ? 'dot-online' : 'dot-offline' ?>"></span>
            <div class="min-w-0">
              <div class="text-sm font-medium truncate"><?= e($d['name']) ?></div>
              <div class="text-xs text-gray-400"><?= e($d['device_id']) ?> · <?= e(time_ago($d['last_seen_at'])) ?></div>
            </div>
            <span class="ml-auto badge <?= $status === 'online' ? 'badge-green' : ($status === 'nonaktif' ? 'badge-red' : 'badge-gray') ?>">
              <?= e(ucfirst($status)) ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
