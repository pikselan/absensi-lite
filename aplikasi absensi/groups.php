<?php
declare(strict_types=1);
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/csrf.php';
require_permission('groups.view');
$registryIssue = false;
try { $registry = tenant_registry(); }
catch (Throwable $error) {
    error_log('Registry grup belum siap: '.$error->getMessage());
    $registry = []; $registryIssue = true;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $slug = post_param('tenant_id');
    if (!isset($registry[$slug]) || !valid_tenant_slug($slug)) { http_response_code(422); exit('Grup tidak tersedia.'); }
    // Auth refreshed against central DB above, before accepting group input.
    platform_log('group.enter',$slug,'Superadmin membuka konteks grup');
    session_regenerate_id(true);
    $_SESSION['tenant_id'] = $slug;
    unset($_SESSION['new_device_token'],$_SESSION['flash'],$_SESSION['csrf_token']);
    redirect('index.php');
}
// Console itself has no active local DB; no old context may contaminate navigation.
unset($_SESSION['tenant_id'],$_SESSION['new_device_token']);
$pageTitle = 'Seluruh Grup'; $activeMenu = 'groups';
$rows = [];
foreach ($registry as $slug=>$tenant) {
    $row = ['slug'=>$slug,'name'=>$tenant['name'],'active'=>($tenant['active'] ?? true) === true,'available'=>false];
    try {
        $db = inspect_group_db($tenant);
        $db->query('SELECT member_id FROM users LIMIT 0');
        if ((int) $db->query("SELECT COUNT(*) FROM roles WHERE name IN ('admin','anggota')")->fetchColumn() !== 2) { throw new RuntimeException('Role grup perlu migrasi.'); }
        $row['members'] = (int) $db->query('SELECT COUNT(*) FROM members')->fetchColumn();
        $row['devices'] = (int) $db->query('SELECT COUNT(*) FROM devices')->fetchColumn();
        $row['records'] = (int) $db->query('SELECT COUNT(*) FROM attendance_records')->fetchColumn();
        $row['accounts'] = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $row['available'] = true;
    } catch (Throwable $error) { error_log('Ringkasan grup gagal '.$slug.': '.$error->getMessage()); }
    $rows[] = $row;
}
$logs = get_control_db()->query('SELECT l.created_at,l.action,l.tenant_slug,l.description,p.username FROM platform_logs l LEFT JOIN platform_users p ON p.id=l.user_id ORDER BY l.id DESC LIMIT 30')->fetchAll();
require __DIR__.'/includes/layout_header.php';
?>
<?php if ($registryIssue): ?><div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4 mb-4">Registry grup belum siap. Administrator server perlu memeriksa TENANTS_FILE atau konfigurasi DB lama, lalu memasang atau memigrasikan database grup sesuai panduan MULTI_TENANT.md. Akun platform Anda tetap terpisah dan data lama tidak diubah.</div><?php endif; ?>
<div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-4 text-sm">Anda masuk sebagai Superadmin. Ringkasan mencakup seluruh grup. Pilih “Kelola data” untuk mengakses anggota, kartu, perangkat, akun, laporan, pengaturan dan audit grup tersebut. Akun Superadmin tidak disalin ke database grup.</div>
<section class="bg-white border rounded-xl overflow-auto mb-5"><table class="w-full text-sm text-left"><thead class="bg-gray-50"><tr><th class="p-3">Grup</th><th>Status</th><th>Anggota</th><th>Akun</th><th>Perangkat</th><th>Transaksi</th><th>Akses</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr class="border-t"><td class="p-3"><?= e($row['name']) ?><div class="text-xs text-gray-500"><?= e($row['slug']) ?></div></td><td><?= $row['active'] ? 'Aktif':'Nonaktif' ?></td>
<?php foreach (['members','accounts','devices','records'] as $key): ?><td><?= e(isset($row[$key]) ? (string) $row[$key] : '—') ?></td><?php endforeach; ?>
<td><?php if ($row['available']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="tenant_id" value="<?= e($row['slug']) ?>"><button class="text-blue-600 p-2">Kelola data</button></form><?php else: ?><span class="text-red-600">DB tidak tersedia / perlu instalasi atau migrasi role</span><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></section>
<section class="bg-white border rounded-xl p-5 overflow-auto"><h2 class="font-semibold mb-3">Audit Superadmin Lintas Grup (30 terbaru)</h2><table class="w-full text-sm text-left"><thead><tr><th>Waktu</th><th>Akun</th><th>Aksi</th><th>Grup</th><th>Keterangan</th></tr></thead><tbody>
<?php foreach ($logs as $log): ?><tr class="border-t"><td class="py-2"><?= e($log['created_at']) ?></td><td><?= e($log['username'] ?? '—') ?></td><td><?= e($log['action']) ?></td><td><?= e($log['tenant_slug'] ?? 'Platform') ?></td><td><?= e($log['description'] ?? '') ?></td></tr><?php endforeach; ?>
</tbody></table></section>
<?php require __DIR__.'/includes/layout_footer.php'; ?>
