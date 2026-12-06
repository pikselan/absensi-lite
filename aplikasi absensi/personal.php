<?php
declare(strict_types=1);
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/validation.php';
require_once __DIR__.'/src/PersonalData.php';
require_permission('personal.view');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { header('Allow: GET'); http_response_code(405); exit('Halaman ini hanya baca.'); }
$db = get_db();
// Identity comes exclusively from refreshed session, never a query/form member ID.
$member = personal_profile($db,current_user());
if (!$member) { http_response_code(403); exit('Identitas anggota tidak tersedia.'); }
$from = get_param('date_from', date('Y-m-01')); $to = get_param('date_to',date('Y-m-d'));
validate_date_filters($from,$to);
[$page,$perPage,$offset] = pagination_params();
$result = personal_records($db,current_user(),$from.' 00:00:00',date('Y-m-d',strtotime($to.' +1 day')).' 00:00:00',$perPage,$offset);
$total = $result['total']; $records = $result['records'];
$cards = personal_cards($db,current_user());
$pageTitle = 'Data Pribadi Saya'; $activeMenu = 'personal';
require __DIR__.'/includes/layout_header.php';
?>
<section class="bg-white border rounded-xl p-5 mb-4"><h2 class="font-semibold mb-3">Identitas Saya</h2>
<dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
<?php foreach (['member_code'=>'Kode','full_name'=>'Nama','email'=>'Email','phone'=>'Telepon','department'=>'Departemen','position'=>'Jabatan','status'=>'Status'] as $key=>$label): ?><div><dt class="text-gray-500"><?= e($label) ?></dt><dd><?= e($member[$key] ?? '—') ?></dd></div><?php endforeach; ?>
</dl><h3 class="font-semibold mt-4 mb-2">Kartu Saya</h3>
<?php if (!$cards): ?><p class="text-gray-500">Belum ada kartu.</p><?php endif; ?>
<?php foreach ($cards as $card): ?><div class="text-sm"><?= e($card['uid']) ?> · <?= e($card['label'] ?? '') ?> · <?= (int) $card['is_active'] ? 'Aktif':'Nonaktif' ?></div><?php endforeach; ?>
</section>
<section class="bg-white border rounded-xl p-5"><h2 class="font-semibold mb-3">Riwayat Absensi Saya</h2>
<form class="flex flex-wrap gap-2 mb-4"><input aria-label="Dari tanggal" type="date" name="date_from" value="<?= e($from) ?>" class="border rounded p-2" required><input aria-label="Sampai tanggal" type="date" name="date_to" value="<?= e($to) ?>" class="border rounded p-2" required><button class="bg-blue-600 text-white p-2 rounded">Tampilkan</button></form>
<div class="overflow-auto"><table class="w-full text-sm text-left"><thead><tr><th>Waktu</th><th>Tipe</th><th>Status</th><th>Terlambat</th></tr></thead><tbody>
<?php if (!$records): ?><tr><td colspan="4" class="py-5 text-gray-500">Tidak ada riwayat pada periode ini.</td></tr><?php endif; ?>
<?php foreach ($records as $record): ?><tr class="border-t"><td class="py-3"><?= e(format_datetime($record['server_time'])) ?></td><td><?= e($record['attendance_type']) ?></td><td><?= e($record['status']) ?></td><td><?= (int) $record['is_late'] ? 'Ya':'Tidak' ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<div class="flex gap-3 mt-4 text-sm"><span><?= e((string) $total) ?> transaksi</span><?php if ($page>1): ?><a class="text-blue-600" href="<?= e(page_url($page-1)) ?>">Sebelumnya</a><?php endif; ?><?php if ($offset+$perPage<$total): ?><a class="text-blue-600" href="<?= e(page_url($page+1)) ?>">Berikutnya</a><?php endif; ?></div>
</section>
<?php require __DIR__.'/includes/layout_footer.php'; ?>
