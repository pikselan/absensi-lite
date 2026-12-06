<?php
/**
 * Absensi Lite — Pengaturan (jam & aturan absensi, zona waktu, sistem)
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/validation.php';

require_permission('settings.view');

$pageTitle = 'Pengaturan';
$activeMenu = 'settings';
$db = get_db();

$timezones = [
    'Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura',
    'Asia/Bangkok', 'Asia/Singapore', 'Asia/Tokyo',
    'Europe/London', 'Europe/Berlin', 'America/New_York', 'UTC',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_permission('settings.edit');
    csrf_require();
    validate_form_input('settings.php');

    $data = [
        ':tz' => post_param('timezone'),
        ':ci_start' => post_param('check_in_start'),
        ':ci_end' => post_param('check_in_end'),
        ':co_start' => post_param('check_out_start'),
        ':co_end' => post_param('check_out_end'),
        ':late' => post_param('late_after'),
        ':dup' => max(0, (int) ($_POST['duplicate_window_seconds'] ?? 60)),
        ':outside' => isset($_POST['allow_outside_window']) ? 1 : 0,
        ':sys' => post_param('system_name'),
        ':by' => current_user()['id'],
    ];

    // Validasi dasar: zona waktu harus dikenal PHP, jam harus format HH:MM.
    $valid = in_array($data[':tz'], $timezones, true);
    foreach ([':ci_start', ':ci_end', ':co_start', ':co_end', ':late'] as $key) {
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $data[$key])) {
            $valid = false;
        }
    }
    if ($data[':sys'] === '') {
        $valid = false;
    }

    if ($data[':ci_start'] >= $data[':ci_end'] || $data[':ci_end'] >= $data[':co_start'] || $data[':co_start'] >= $data[':co_end'] || $data[':late'] < $data[':ci_start'] || $data[':late'] > $data[':ci_end'] || (int) ($_POST['duplicate_window_seconds'] ?? -1) < 0 || $data[':dup'] > 3600) {
        $valid = false;
    }
    $db->beginTransaction();
    $oldZone = $db->query('SELECT timezone FROM attendance_settings WHERE id=1 FOR UPDATE')->fetchColumn();
    if ($data[':tz'] !== $oldZone && $db->query('SELECT id FROM attendance_records LIMIT 1')->fetchColumn() !== false) {
        $db->rollBack();
        flash('error', 'Zona waktu tidak dapat diganti setelah ada transaksi. Perubahan memerlukan migrasi waktu terencana dan backup.');
        redirect('settings.php');
    }
    if (!$valid) {
        $db->rollBack();
        flash('error', 'Pengaturan tidak valid. Periksa kembali zona waktu dan format jam (HH:MM).');
    } else {
        try {
            $stmt = $db->prepare(
                'UPDATE attendance_settings SET
                 timezone = :tz, check_in_start = :ci_start, check_in_end = :ci_end,
                 check_out_start = :co_start, check_out_end = :co_end, late_after = :late,
                 duplicate_window_seconds = :dup, allow_outside_window = :outside,
                 system_name = :sys, updated_by = :by
                 WHERE id = 1'
            );
            $stmt->execute($data);
            $db->commit();
            log_activity('settings.update', 'attendance_settings', '1', 'Mengubah pengaturan absensi');
            flash('success', 'Pengaturan berhasil disimpan.');
        } catch (PDOException $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            error_log('settings.update: ' . $e->getMessage());
            flash('error', 'Gagal menyimpan pengaturan.');
        }
    }
    redirect('settings.php');
}

$settings = $db->query('SELECT * FROM attendance_settings WHERE id = 1')->fetch();
if (!$settings) {
    $settings = [
        'timezone' => 'Asia/Jakarta', 'check_in_start' => '06:00:00', 'check_in_end' => '10:00:00',
        'check_out_start' => '16:00:00', 'check_out_end' => '21:00:00', 'late_after' => '08:00:00',
        'duplicate_window_seconds' => 60, 'allow_outside_window' => 0, 'system_name' => APP_NAME,
    ];
}

function time_value(?string $time): string
{
    return substr((string) $time, 0, 5); // "HH:MM"
}

$canEdit = has_permission('settings.edit');

require __DIR__ . '/includes/layout_header.php';
?>
<div class="max-w-2xl bg-white rounded-xl border border-gray-200 p-6">
  <h2 class="font-semibold mb-1">Aturan Absensi</h2>
  <p class="text-sm text-gray-500 mb-5">Waktu transaksi selalu menggunakan waktu server. Perangkat offline jika tidak heartbeat &gt; <?= e((string) DEVICE_OFFLINE_AFTER) ?> detik.</p>

  <form method="post" action="settings.php" class="space-y-4 text-sm">
    <?= csrf_field() ?>
    <div>
      <label class="block font-medium mb-1">Nama Sistem</label>
      <input name="system_name" <?= $canEdit ? '' : 'disabled' ?> class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e($settings['system_name']) ?>">
    </div>
    <div>
      <label class="block font-medium mb-1">Zona Waktu</label>
      <select name="timezone" <?= $canEdit ? '' : 'disabled' ?> class="w-full border border-gray-300 rounded-lg px-3 py-2">
        <?php foreach ($timezones as $tz): ?>
          <option value="<?= e($tz) ?>" <?= $settings['timezone'] === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="grid grid-cols-2 gap-3">
      <div>
        <label class="block font-medium mb-1">Check-in Mulai</label>
        <input name="check_in_start" type="time" <?= $canEdit ? '' : 'disabled' ?> class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e(time_value($settings['check_in_start'])) ?>">
      </div>
      <div>
        <label class="block font-medium mb-1">Check-in Selesai</label>
        <input name="check_in_end" type="time" <?= $canEdit ? '' : 'disabled' ?> class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e(time_value($settings['check_in_end'])) ?>">
      </div>
      <div>
        <label class="block font-medium mb-1">Check-out Mulai</label>
        <input name="check_out_start" type="time" <?= $canEdit ? '' : 'disabled' ?> class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e(time_value($settings['check_out_start'])) ?>">
      </div>
      <div>
        <label class="block font-medium mb-1">Check-out Selesai</label>
        <input name="check_out_end" type="time" <?= $canEdit ? '' : 'disabled' ?> class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e(time_value($settings['check_out_end'])) ?>">
      </div>
      <div>
        <label class="block font-medium mb-1">Terlambat Setelah</label>
        <input name="late_after" type="time" <?= $canEdit ? '' : 'disabled' ?> class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e(time_value($settings['late_after'])) ?>">
      </div>
      <div>
        <label class="block font-medium mb-1">Cegah Duplikat (detik)</label>
        <input name="duplicate_window_seconds" type="number" min="0" max="3600" <?= $canEdit ? '' : 'disabled' ?> class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e((string) $settings['duplicate_window_seconds']) ?>">
      </div>
    </div>
    <label class="flex items-center gap-2">
      <input type="checkbox" name="allow_outside_window" value="1" <?= $canEdit ? '' : 'disabled' ?> <?= (int) $settings['allow_outside_window'] === 1 ? 'checked' : '' ?>>
      Izinkan check-in/check-out di luar jendela jam (mode toggle otomatis)
    </label>
    <?php if ($canEdit): ?>
      <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white rounded-lg px-4 py-2 font-medium">Simpan Pengaturan</button>
    <?php endif; ?>
  </form>
</div>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
