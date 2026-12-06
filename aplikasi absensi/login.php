<?php
/**
 * Absensi Lite — Halaman login
 */
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/rate_limiter.php';

if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user'])) {
    redirect('index.php');
}

$error = '';
if (($_GET['expired'] ?? '') === '1') {
    $error = 'Sesi Anda telah berakhir karena tidak aktif. Silakan login kembali.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    $username = post_param('username');
    $password = (string) ($_POST['password'] ?? '');

    // Rate limit login per IP.
    $rateKey = 'login_' . client_ip();
    $max = (int) env('LOGIN_RATE_MAX', '10');
    $window = (int) env('LOGIN_RATE_WINDOW', '300');
    if (!rate_limit_hit($rateKey, $max, $window)) {
        $error = 'Terlalu banyak percobaan login. Coba lagi beberapa menit kemudian.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        try {
            $tenantId = post_param('tenant_id');
            tenant_context($tenantId);
            $stmt = get_db()->prepare(
                'SELECT u.*, r.name AS role_name
                 FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.username = :username LIMIT 1'
            );
            $stmt->execute([':username' => $username]);
            $user = $stmt->fetch();

            if (!$user || (int) $user['is_active'] !== 1 || !password_verify($password, $user['password_hash'])) {
                // Pesan generik: jangan bocorkan apakah username ada atau tidak.
                $error = 'Username atau password salah.';
            } else {
                // Login berhasil: perbarui session ID (cegah session fixation).
                session_regenerate_id(true);
                $_SESSION['tenant_id'] = $tenantId;
                $_SESSION['user'] = [
                    'tenant_id' => $tenantId,
                    'id' => (int) $user['id'],
                    'name' => $user['name'],
                    'username' => $user['username'],
                    'email' => $user['email'],
                    'role_id' => (int) $user['role_id'],
                    'role_name' => $user['role_name'],
                ];
                $_SESSION['last_active'] = time();

                $upd = get_db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
                $upd->execute([':id' => (int) $user['id']]);

                rate_limit_clear($rateKey);

                try {
                    $log = get_db()->prepare(
                        'INSERT INTO activity_logs (user_id, action, entity, description, ip_address, user_agent)
                         VALUES (:uid, :action, :entity, :desc, :ip, :ua)'
                    );
                    $log->execute([
                        ':uid' => (int) $user['id'],
                        ':action' => 'login',
                        ':entity' => 'user',
                        ':desc' => 'Login berhasil',
                        ':ip' => client_ip(),
                        ':ua' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512),
                    ]);
                } catch (Throwable $e) {
                    error_log('Gagal menulis log login: ' . $e->getMessage());
                }

                redirect('index.php');
            }
        } catch (Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
            $error = 'Kode instansi, username, atau password salah, atau layanan tidak tersedia.';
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
        <label for="tenant_id" class="block text-sm font-medium mb-1">Kode Instansi</label>
        <input id="tenant_id" name="tenant_id" required maxlength="50" pattern="[a-z0-9][a-z0-9-]{1,49}" autocomplete="organization" class="w-full border border-gray-300 rounded-lg px-3 py-2" value="<?= e(post_param('tenant_id')) ?>" placeholder="mis. kantor-a">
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
