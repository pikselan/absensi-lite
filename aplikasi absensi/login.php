<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/rate_limiter.php';
if (!empty($_SESSION['user']) && (int) ($_SESSION['auth_version'] ?? 0) === 3) {
    require_login(); redirect(home_url());
}
$error = ($_GET['expired'] ?? '') === '1' ? 'Silakan login kembali.' : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $username = post_param('username');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $scope = post_param('login_scope');
    if (!rate_limit_hit('login_' . client_ip(), (int) env('LOGIN_RATE_MAX','10'), (int) env('LOGIN_RATE_WINDOW','300'))) {
        $error = 'Terlalu banyak percobaan login. Coba lagi nanti.';
    } else {
        try {
            if ($username === '' || strlen($username)>50 || $password === '' || strlen($password)>72 || !in_array($scope,['group','platform'],true)) { throw new DomainException('Input login tidak valid.'); }
            $tenantId = null;
            if ($scope === 'platform') {
                $db = get_control_db();
                $stmt = $db->prepare('SELECT * FROM platform_users WHERE username=?');
            } else {
                $tenantId = post_param('tenant_id');
                if ($tenantId === '' && env('TENANTS_FILE') === '' && !is_file(__DIR__.'/config/tenants.json') && env('DB_NAME') !== '') { $tenantId = env('LEGACY_GROUP_CODE','utama'); }
                tenant_context($tenantId);
                $db = get_db();
                $stmt = $db->prepare('SELECT u.*,r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.username=?');
            }
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            if (!$user || !(int) $user['is_active'] || !password_verify($password, $user['password_hash'])) { throw new DomainException('Kredensial salah.'); }
            if ($scope === 'group') {
                if (!valid_local_identity($user)) { throw new DomainException('Identitas belum dimigrasi/dihubungkan.'); }
                if ($user['role_name'] === 'anggota') {
                    $stmt = $db->prepare("SELECT id FROM members WHERE id=? AND status='active'");
                    $stmt->execute([$user['member_id']]);
                    if (!$stmt->fetchColumn()) { throw new DomainException('Anggota tidak aktif.'); }
                }
            } else { $user['role_name'] = 'superadmin'; $user['member_id'] = null; }
            session_regenerate_id(true);
            $_SESSION = ['auth_hash'=>$user['password_hash'],'auth_version'=>3,'auth_scope'=>$scope,'last_active'=>time(), 'user'=>[
                'id'=>(int) $user['id'],'name'=>$user['name'],'username'=>$user['username'],
                'email'=>$user['email'],'role_name'=>$user['role_name'],'member_id'=>$user['member_id'] ?? null,
                'tenant_id'=>$tenantId,
            ]];
            if ($tenantId !== null) { $_SESSION['tenant_id'] = $tenantId; }
            $table = $scope === 'platform' ? 'platform_users' : 'users';
            $db->prepare("UPDATE $table SET last_login_at=NOW() WHERE id=?")->execute([$user['id']]);
            log_activity('login');
            redirect(home_url());
        } catch (Throwable $exception) {
            error_log('Login gagal: ' . $exception->getMessage());
            $error = 'Login gagal. Periksa jenis login, kode grup, username dan password. Hubungi administrator jika akun belum dimigrasi atau dihubungkan ke anggota.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — <?= e(APP_NAME) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="min-h-screen bg-gray-50 flex items-center justify-center p-4">
  <div class="w-full max-w-md bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
    <div class="flex items-center gap-3 mb-6">
      <div class="w-10 h-10 rounded-lg bg-blue-600 text-white flex items-center justify-center font-bold text-xl">A</div>
      <div>
        <h1 class="text-xl font-semibold leading-tight"><?= e(APP_NAME) ?></h1>
        <p class="text-sm text-gray-500">Sistem Absensi RFID</p>
      </div>
    </div>

    <?php if ($error !== ''): ?>
      <div class="mb-4 px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">
        <?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="post" action="login.php" class="space-y-4">
      <?= csrf_field() ?>
      <div>
        <label for="login_scope" class="block text-sm font-medium mb-1">Jenis Login</label>
        <select id="login_scope" name="login_scope" class="w-full border border-gray-300 rounded-lg px-3 py-2">
          <option value="group">Admin / Anggota grup</option>
          <option value="platform" <?= post_param('login_scope') === 'platform' ? 'selected' : '' ?>>Superadmin (seluruh grup)</option>
        </select>
      </div>
      <div>
        <label for="tenant_id" class="block text-sm font-medium mb-1">Kode Grup (kosongkan untuk Superadmin)</label>
        <input id="tenant_id" name="tenant_id" maxlength="50" pattern="[a-z0-9][a-z0-9-]{1,49}" autocomplete="organization" class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e(post_param('tenant_id')) ?>" placeholder="mis. kantor-a">
      </div>
      <div>
        <label for="username" class="block text-sm font-medium mb-1">Username</label>
        <input id="username" name="username" type="text" required autocomplete="username"
               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
               value="<?= e(post_param('username')) ?>">
      </div>
      <div>
        <label for="password" class="block text-sm font-medium mb-1">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password"
               class="w-full border border-gray-300 rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500">
      </div>
      <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg px-4 py-2">
        Masuk
      </button>
    </form>

    <p class="mt-6 text-xs text-gray-400 text-center">Gunakan akun yang diberikan administrator. Hubungi admin jika terkunci.</p>
  </div>
</body>
</html>
