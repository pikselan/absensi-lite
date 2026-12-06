<?php
/**
 * Absensi Lite — Header layout (sidebar + topbar)
 * Dipakai oleh semua halaman setelah login.
 * Variabel: $pageTitle (string), $activeMenu (string)
 */
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

$user = current_user();
$pageTitle = $pageTitle ?? APP_NAME;
$activeMenu = $activeMenu ?? '';

function menu_active(string $menu, string $active): string
{
    return $menu === $active
        ? 'bg-blue-600 text-white'
        : 'text-gray-700 hover:bg-gray-100';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-gray-50 text-gray-800 antialiased">

<div class="min-h-screen flex">
  <!-- Sidebar -->
  <aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-gray-200 transform -translate-x-full lg:translate-x-0 transition-transform duration-200 flex flex-col">
    <div class="h-16 flex items-center gap-3 px-5 border-b border-gray-200">
      <div class="w-9 h-9 rounded-lg bg-blue-600 text-white flex items-center justify-center font-bold text-lg">A</div>
      <div>
        <div class="font-semibold leading-tight"><?= e(APP_NAME) ?></div>
        <div class="text-xs text-gray-500 leading-tight"><?= e((is_superadmin() && empty($_SESSION['tenant_id'])) ? 'Seluruh grup' : tenant_context()['name']) ?></div>
      </div>
    </div>

    <nav class="flex-1 overflow-y-auto p-3 space-y-1 text-sm">
      <?php if (has_permission('groups.view')): ?>
      <a href="groups.php" class="block px-3 py-2 rounded-lg <?= menu_active('groups', $activeMenu) ?>">Seluruh Grup</a>
      <?php endif; ?>
      <?php if (has_permission('personal.view')): ?>
      <a href="personal.php" class="block px-3 py-2 rounded-lg <?= menu_active('personal', $activeMenu) ?>">Data Pribadi Saya</a>
      <?php elseif (!is_superadmin() || !empty($_SESSION['tenant_id'])): ?>
      <a href="index.php" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= menu_active('dashboard', $activeMenu) ?>">
        <span class="w-5 text-center">▦</span> Dashboard Grup
      </a>
      <?php endif; ?>
      <?php if (has_permission('members.view') && (!is_superadmin() || !empty($_SESSION['tenant_id']))): ?>
      <a href="members.php" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= menu_active('members', $activeMenu) ?>">
        <span class="w-5 text-center">◉</span> Anggota
      </a>
      <?php endif; ?>
      <?php if (has_permission('cards.view') && (!is_superadmin() || !empty($_SESSION['tenant_id']))): ?>
      <a href="cards.php" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= menu_active('cards', $activeMenu) ?>">
        <span class="w-5 text-center">▭</span> Kartu RFID
      </a>
      <?php endif; ?>
      <?php if (has_permission('devices.view') && (!is_superadmin() || !empty($_SESSION['tenant_id']))): ?>
      <a href="devices.php" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= menu_active('devices', $activeMenu) ?>">
        <span class="w-5 text-center">⬢</span> Perangkat ESP32
      </a>
      <?php endif; ?>
      <?php if (has_permission('attendance.view') && (!is_superadmin() || !empty($_SESSION['tenant_id']))): ?>
      <a href="attendance.php" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= menu_active('attendance', $activeMenu) ?>">
        <span class="w-5 text-center">✓</span> Riwayat Absensi
      </a>
      <?php endif; ?>
      <?php if (has_permission('reports.view') && (!is_superadmin() || !empty($_SESSION['tenant_id']))): ?>
      <a href="reports.php" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= menu_active('reports', $activeMenu) ?>">
        <span class="w-5 text-center">▤</span> Laporan
      </a>
      <?php endif; ?>
      <?php if (has_permission('settings.view') && (!is_superadmin() || !empty($_SESSION['tenant_id']))): ?>
      <a href="settings.php" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= menu_active('settings', $activeMenu) ?>">
        <span class="w-5 text-center">⚙</span> Pengaturan
      </a>
      <?php endif; ?>
      <?php if (has_permission('users.view') && (!is_superadmin() || !empty($_SESSION['tenant_id']))): ?>
      <a href="users.php" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= menu_active('users', $activeMenu) ?>">
        <span class="w-5 text-center">👤</span> Pengguna
      </a>
      <?php endif; ?>
      <?php if (has_permission('logs.view') && (!is_superadmin() || !empty($_SESSION['tenant_id']))): ?>
      <a href="activity-logs.php" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= menu_active('logs', $activeMenu) ?>">
        <span class="w-5 text-center">☰</span> Log Aktivitas
      </a>
      <?php endif; ?>
    </nav>

    <div class="p-4 border-t border-gray-200 text-xs text-gray-500">
      <div class="font-medium text-gray-700"><?= e($user['name'] ?? '-') ?></div>
      <div class="capitalize"><?= e($user['role_name'] ?? '-') ?> · <?= e($user['username'] ?? '') ?></div>
      <form method="post" action="logout.php"><?= csrf_field() ?><button class="mt-2 text-red-600 hover:underline">Keluar</button></form>
    </div>
  </aside>

  <!-- Overlay untuk mobile -->
  <div id="sidebar-overlay" class="fixed inset-0 bg-black/40 z-30 hidden lg:hidden"></div>

  <!-- Konten utama -->
  <div class="flex-1 lg:ml-64 flex flex-col min-h-screen">
    <header class="h-16 bg-white border-b border-gray-200 flex items-center gap-3 px-4 sm:px-6 sticky top-0 z-20">
      <button id="sidebar-toggle" class="lg:hidden p-2 rounded-lg hover:bg-gray-100" aria-label="Menu">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
      </button>
      <h1 class="text-lg font-semibold"><?= e($pageTitle) ?></h1>
      <div class="ml-auto text-sm text-gray-500 hidden sm:block">
        <?= e(date('d/m/Y H:i T')) ?>
      </div>
    </header>

    <main class="flex-1 p-4 sm:p-6 max-w-7xl w-full mx-auto">
      <?php $flash = get_flash(); if ($flash): ?>
        <div class="mb-4 px-4 py-3 rounded-lg border <?= $flash['type'] === 'success' ? 'bg-green-50 border-green-200 text-green-800' : 'bg-red-50 border-red-200 text-red-800' ?>">
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>
