(function () {
  const input = document.getElementById('searchPasienInput');
  const tbody = document.getElementById('searchPasienBody');
  const statusEl = document.getElementById('searchPasienStatus');
  if (!input || !tbody) return;

  const apiUrl = input.dataset.apiUrl;
  const detailBaseUrl = input.dataset.detailUrl;
  let timer = null;

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  async function runSearch(query) {
    if (statusEl) statusEl.textContent = 'Mencari...';
    try {
      const res = await fetch(`${apiUrl}?q=${encodeURIComponent(query)}`);
      const data = await res.json();
      const rows = data.results || [];

      if (rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Pasien tidak ditemukan.</td></tr>';
        if (statusEl) statusEl.textContent = '0 hasil ditemukan.';
        return;
      }

      tbody.innerHTML = rows.map((p) => `
        <tr>
          <td class="fw-semibold">${escapeHtml(p.no_rm)}</td>
          <td>${escapeHtml(p.nik)}</td>
          <td>${escapeHtml(p.nama)}</td>
          <td>${escapeHtml(p.tanggal_lahir)}</td>
          <td>${escapeHtml(p.telepon)}</td>
          <td class="text-end">
            <a href="${detailBaseUrl}?pasien_id=${encodeURIComponent(p.pasien_id)}" class="btn btn-sm btn-outline-primary">
              Lihat Rekam Medis
            </a>
          </td>
        </tr>
      `).join('');

      if (statusEl) statusEl.textContent = `${rows.length} pasien ditampilkan.`;
    } catch (e) {
      if (statusEl) statusEl.textContent = 'Terjadi kesalahan saat mencari.';
    }
  }

  input.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(() => runSearch(input.value.trim()), 200);
  });

  runSearch(input.value.trim());
})();
