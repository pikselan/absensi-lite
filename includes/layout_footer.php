<?php
/**
 * Absensi Lite — Footer layout + JavaScript global
 */
declare(strict_types=1);
?>
    </main>

    <footer class="px-6 py-4 text-xs text-gray-400 border-t border-gray-200 bg-white">
      <?= e(APP_NAME) ?> · Sistem Absensi RFID berbasis ESP32 · Waktu server: <?= e(date('Y-m-d H:i:s')) ?>
    </footer>
  </div>
</div>

<!-- Toast notifikasi -->
<div id="toast" class="fixed bottom-4 right-4 z-50 hidden max-w-sm w-full px-4 py-3 rounded-lg shadow-lg text-sm"></div>

<script src="assets/js/app.js"></script>
</body>
</html>
