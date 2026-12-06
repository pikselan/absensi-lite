<?php
declare(strict_types=1);
$selectReplaced = $historyReady ? "EXISTS (SELECT 1 FROM card_history ch WHERE ch.old_card_id=c.id AND ch.action='replaced')" : '0';
$stmt = $db->prepare("SELECT c.*, $selectReplaced AS was_replaced FROM rfid_cards c WHERE c.member_id=? ORDER BY c.is_active DESC,c.id DESC");
$stmt->execute([$selectedMember['id']]); $cards = $stmt->fetchAll();
$history = []; $historyTotal = 0; $historyPage = max(1,(int) ($_GET['history_page'] ?? 1)); $historyOffset = ($historyPage-1)*15;
if ($historyReady) {
    $stmt = $db->prepare('SELECT COUNT(*) FROM card_history WHERE member_id=?'); $stmt->execute([$selectedMember['id']]); $historyTotal = (int) $stmt->fetchColumn();
    $stmt = $db->prepare("SELECT h.*,u.name AS actor_name FROM card_history h LEFT JOIN users u ON u.id=h.user_id WHERE h.member_id=? ORDER BY h.id DESC LIMIT 15 OFFSET $historyOffset");
    $stmt->execute([$selectedMember['id']]); $history = $stmt->fetchAll();
}
$historyLabels = ['registered'=>'Kartu didaftarkan','replaced'=>'Kartu diganti','activated'=>'Kartu diaktifkan','deactivated'=>'Kartu dinonaktifkan','baseline'=>'Pencatatan data lama'];
?>
<section id="member-cards" class="bg-white border border-gray-200 rounded-xl p-5 mb-5 scroll-mt-20">
<div class="flex flex-wrap gap-3 items-start justify-between mb-4"><div><h2 class="font-semibold text-lg">Kartu milik <?= e($selectedMember['full_name']) ?></h2><p class="text-sm text-gray-500"><?= e($selectedMember['member_code']) ?> · <?= $selectedMember['status']==='active' ? 'Anggota aktif':'Anggota nonaktif' ?></p></div><a href="members.php" class="text-blue-600 text-sm">Tutup detail</a></div>
<p class="text-sm text-gray-500 mb-4">Kartu yang hilang dapat diganti. Kartu lama akan dinonaktifkan, sementara riwayat dan absensi sebelumnya tetap tersimpan.</p>
<div class="table-responsive"><table class="min-w-full text-left text-sm"><thead class="bg-gray-50 text-gray-500"><tr><th class="p-3">Nomor kartu</th><th class="p-3">Status</th><th class="p-3">Terdaftar</th><th class="p-3">Tindakan</th></tr></thead><tbody>
<?php if (!$cards): ?><tr><td colspan="4" class="p-4 text-yellow-700">Anggota ini belum memiliki kartu. Lengkapi dengan menambahkan kartu di bawah.</td></tr><?php endif; ?>
<?php foreach ($cards as $card): ?>
<tr class="border-t align-top"><td class="p-3 font-mono"><?= e($card['uid']) ?><?php if ($card['label']): ?><div class="text-xs font-sans text-gray-500"><?= e($card['label']) ?></div><?php endif; ?></td><td class="p-3"><span class="badge <?= (int) $card['is_active'] ? 'badge-green':'badge-gray' ?>"><?= (int) $card['is_active'] ? 'Aktif':((int) $card['was_replaced'] ? 'Sudah diganti':'Nonaktif') ?></span></td><td class="p-3 whitespace-nowrap"><?= e(format_datetime($card['created_at'])) ?></td><td class="p-3 space-y-2">
<?php if ($historyReady && has_permission('cards.replace') && !(int) $card['was_replaced'] && $selectedMember['status']==='active'): ?>
<details><summary class="cursor-pointer text-blue-600">Ganti kartu</summary>
<form method="post" action="members.php" class="mt-2 space-y-2 max-w-sm" data-confirm="Ganti kartu ini? Kartu lama akan dinonaktifkan dan riwayat disimpan.">
<?= csrf_field() ?><input type="hidden" name="action" value="card_replace"><input type="hidden" name="member_id" value="<?= e((string) $selectedMember['id']) ?>"><input type="hidden" name="card_id" value="<?= e((string) $card['id']) ?>">
<label class="block">Nomor kartu baru<input name="uid" required maxlength="64" placeholder="Contoh: A1B2C3D4" class="block w-full border rounded-lg p-2 font-mono uppercase"></label>
<label class="block">Alasan penggantian<input name="reason" required maxlength="500" placeholder="Misalnya kartu hilang atau rusak" class="block w-full border rounded-lg p-2"></label>
<button class="bg-blue-600 text-white rounded-lg px-3 py-2">Simpan penggantian</button></form></details>
<?php endif; ?>
<?php if ($historyReady && has_permission('cards.deactivate') && !(int) $card['was_replaced'] && ((int) $card['is_active'] || $selectedMember['status']==='active')): ?>
<details><summary class="cursor-pointer text-red-600"><?= (int) $card['is_active'] ? 'Nonaktifkan kartu':'Aktifkan kartu' ?></summary>
<form method="post" action="members.php" class="mt-2 space-y-2 max-w-sm" data-confirm="Simpan perubahan status kartu ini?">
<?= csrf_field() ?><input type="hidden" name="action" value="card_status"><input type="hidden" name="member_id" value="<?= e((string) $selectedMember['id']) ?>"><input type="hidden" name="card_id" value="<?= e((string) $card['id']) ?>"><input type="hidden" name="is_active" value="<?= (int) $card['is_active'] ? '0':'1' ?>">
<label class="block">Alasan<input name="reason" required maxlength="500" class="block w-full border rounded-lg p-2"></label><button class="border rounded-lg px-3 py-2">Simpan status</button></form></details>
<?php endif; ?>
</td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if ($historyReady && has_permission('cards.create') && $selectedMember['status']==='active'): ?>
<details class="mt-4 border rounded-lg p-3" <?= !$cards ? 'open':'' ?>><summary class="cursor-pointer text-blue-600 font-medium">Tambah kartu untuk anggota ini</summary>
<form method="post" action="members.php" class="mt-3 flex flex-wrap gap-3 items-end text-sm">
<?= csrf_field() ?><input type="hidden" name="action" value="card_add"><input type="hidden" name="member_id" value="<?= e((string) $selectedMember['id']) ?>">
<label>Nomor kartu<input name="uid" required maxlength="64" placeholder="Contoh: A1B2C3D4" class="block border rounded-lg p-2 font-mono uppercase"></label><label class="flex-1 min-w-[200px]">Alasan / keterangan<input name="reason" required maxlength="500" placeholder="Misalnya kartu pertama atau kartu tambahan" class="block w-full border rounded-lg p-2"></label><button class="bg-blue-600 text-white rounded-lg px-4 py-2">Daftarkan kartu</button></form>
<p class="text-xs text-gray-500 mt-2">Untuk kartu hilang, gunakan Ganti Kartu agar kartu lama otomatis dinonaktifkan. Kartu yang sudah terdaftar tidak dipindahkan ke anggota lain.</p></details>
<?php endif; ?>
<div id="card-history" class="mt-6 scroll-mt-20"><h3 class="font-semibold mb-3">Riwayat Kartu Anggota</h3>
<div class="table-responsive"><table class="min-w-full text-sm text-left"><thead class="bg-gray-50 text-gray-500"><tr><th class="p-3">Waktu</th><th class="p-3">Perubahan</th><th class="p-3">Kartu sebelumnya</th><th class="p-3">Kartu sesudahnya</th><th class="p-3">Alasan</th><th class="p-3">Petugas</th></tr></thead><tbody>
<?php if (!$history): ?><tr><td colspan="6" class="p-4 text-gray-500"><?= $historyReady ? 'Belum ada catatan perubahan.':'Riwayat menunggu pembaruan aplikasi oleh pengelola.' ?></td></tr><?php endif; ?>
<?php foreach ($history as $entry): ?><tr class="border-t align-top"><td class="p-3 whitespace-nowrap"><?= e(format_datetime($entry['created_at'])) ?></td><td class="p-3"><?= e($historyLabels[$entry['action']] ?? 'Perubahan kartu') ?></td><td class="p-3 font-mono"><?= e($entry['old_uid'] ?? '—') ?></td><td class="p-3 font-mono"><?= e($entry['new_uid'] ?? '—') ?></td><td class="p-3 whitespace-pre-wrap"><?= e($entry['reason']) ?></td><td class="p-3"><?= e($entry['actor_name'] ?? 'Tidak tercatat / data lama') ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<div class="flex gap-3 items-center mt-3 text-sm text-gray-500"><span><?= e((string) $historyTotal) ?> catatan</span><?php if ($historyPage>1): ?><a class="text-blue-600" href="members.php?view=<?= e((string) $selectedMember['id']) ?>&amp;history_page=<?= $historyPage-1 ?>#card-history">Sebelumnya</a><?php endif; ?><?php if ($historyOffset+15<$historyTotal): ?><a class="text-blue-600" href="members.php?view=<?= e((string) $selectedMember['id']) ?>&amp;history_page=<?= $historyPage+1 ?>#card-history">Berikutnya</a><?php endif; ?></div></div>
</section>
