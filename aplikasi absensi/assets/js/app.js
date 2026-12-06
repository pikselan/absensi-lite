// Absensi Lite — JavaScript global (Vanilla JS + Fetch API)

/** Tampilkan toast notifikasi. */
function showToast(message, type = 'success') {
  const toast = document.getElementById('toast');
  if (!toast) return;
  toast.textContent = message;
  toast.className = 'fixed bottom-4 right-4 z-50 max-w-sm w-full px-4 py-3 rounded-lg shadow-lg text-sm ' +
    (type === 'success' ? 'bg-green-600 text-white' : 'bg-red-600 text-white');
  toast.classList.remove('hidden');
  setTimeout(() => toast.classList.add('hidden'), 4000);
}

/** Konfirmasi sebelum submit form dengan atribut data-confirm. */
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });

  // Toggle sidebar mobile.
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebar-overlay');
  const toggle = document.getElementById('sidebar-toggle');
  const closeSidebar = () => {
    sidebar?.classList.add('-translate-x-full');
    overlay?.classList.add('hidden');
  };
  toggle?.addEventListener('click', () => {
    sidebar?.classList.toggle('-translate-x-full');
    overlay?.classList.toggle('hidden');
  });
  overlay?.addEventListener('click', closeSidebar);

  // Salin teks (mis. token perangkat) ke clipboard.
  document.querySelectorAll('[data-copy]').forEach((el) => {
    el.addEventListener('click', async () => {
      const text = el.getAttribute('data-copy') || '';
      try {
        await navigator.clipboard.writeText(text);
        showToast('Berhasil disalin ke clipboard.');
      } catch (err) {
        showToast('Gagal menyalin. Salin manual.', 'error');
      }
    });
  });
});

/**
 * Helper Fetch API untuk pemanggilan API JSON.
 * Contoh: await apiPost('api/v1/device/heartbeat', {...})
 */
async function apiPost(url, body) {
  const response = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
    body: JSON.stringify(body),
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    throw new Error(data.message || ('HTTP ' + response.status));
  }
  return data;
}

/** Muat ulang otomatis elemen [data-autorefresh] setiap N detik (ms). */
function startAutoRefresh() {
  document.querySelectorAll('[data-autorefresh]').forEach((el) => {
    const ms = parseInt(el.getAttribute('data-autorefresh') || '30000', 10);
    let pending = false;
    if (ms > 0) setInterval(async () => {
      if (pending || document.hidden) return;
      pending = true;
      try {
        const response = await fetch(window.location.href, { headers: { 'Accept': 'text/html' }, cache: 'no-store' });
        if (response.redirected) { window.location.assign(response.url); return; }
        if (!response.ok) throw new Error('Gagal memperbarui dashboard.');
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const updated = page.querySelector('[data-autorefresh]');
        if (updated) el.replaceChildren(...updated.childNodes);
      } catch (error) { showToast('Pembaruan gagal. Data terakhir tetap ditampilkan.', 'error'); }
      finally { pending = false; }
    }, ms);
  });
}
document.addEventListener('DOMContentLoaded', startAutoRefresh);
