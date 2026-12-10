<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_once dirname(__DIR__) . '/includes/billing_helper.php';
require_role(['kasir']);

$preselectKunjunganId = (int)($_GET['kunjungan_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $kunjunganId = (int)($_POST['kunjungan_id'] ?? 0);
    $polisId     = (int)($_POST['polis_id'] ?? 0);
    $jumlahKlaim = (float)($_POST['jumlah_klaim'] ?? 0);

    if ($kunjunganId <= 0 || $polisId <= 0 || $jumlahKlaim <= 0) {
        set_flash('danger', 'Pilih kunjungan, polis pasien, dan jumlah klaim > 0.');
        redirect('kasir/klaim.php');
    }

    try {
        $pdo->beginTransaction();

        $stK = $pdo->prepare('SELECT kunjungan_id, pasien_id FROM kunjungan WHERE kunjungan_id = ? LIMIT 1');
        $stK->execute([$kunjunganId]);
        $kunj = $stK->fetch();
        if (!$kunj) {
            throw new RuntimeException('Kunjungan tidak ditemukan.');
        }

        $stP = $pdo->prepare('SELECT polis_id FROM polis WHERE polis_id = ? AND pasien_id = ? LIMIT 1');
        $stP->execute([$polisId, (int)$kunj['pasien_id']]);
        if (!$stP->fetch()) {
            throw new RuntimeException('Polis yang dipilih bukan milik pasien pada kunjungan tersebut.');
        }

        $tagihanId = ensure_tagihan_exists($pdo, $kunjunganId);
        $pdo->prepare(
            "INSERT INTO klaim_asuransi (tagihan_id, polis_id, jumlah_klaim, status_klaim, tanggal_ajuan)
             VALUES (?, ?, ?, 'diajukan', CURDATE())"
        )->execute([$tagihanId, $polisId, $jumlahKlaim]);

        $pdo->commit();
        set_flash('success', 'Klaim asuransi berhasil diajukan ke penjamin.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Gagal mengajukan klaim: ' . $e->getMessage());
    }
    redirect('kasir/klaim.php');
}

$kunjunganOptions = $pdo->query(
    "SELECT k.kunjungan_id, k.pasien_id, k.tanggal, p.no_rm, p.nama AS pasien_nama,
            (COALESCE((SELECT SUM(dt.jumlah * dt.harga_satuan) FROM detail_tindakan dt WHERE dt.kunjungan_id = k.kunjungan_id), 0)
             + COALESCE((SELECT SUM(r.jumlah * o.harga) FROM resep r JOIN obat o ON o.obat_id = r.obat_id WHERE r.kunjungan_id = k.kunjungan_id), 0)) AS total_tagihan
     FROM kunjungan k
     JOIN pasien p ON p.pasien_id = k.pasien_id
     WHERE k.status IN ('menunggu_pembayaran', 'selesai')
     ORDER BY k.tanggal DESC, k.kunjungan_id DESC"
)->fetchAll();

$polisOptions = $pdo->query(
    'SELECT pl.polis_id, pl.pasien_id, pl.nomor_polis, a.nama_asuransi
     FROM polis pl
     JOIN asuransi a ON a.asuransi_id = pl.asuransi_id
     ORDER BY a.nama_asuransi ASC'
)->fetchAll();

$klaimList = $pdo->query(
    'SELECT ka.*, t.kunjungan_id, p.no_rm, p.nama AS pasien_nama, pl.nomor_polis, a.nama_asuransi
     FROM klaim_asuransi ka
     JOIN tagihan t ON t.tagihan_id = ka.tagihan_id
     JOIN kunjungan k ON k.kunjungan_id = t.kunjungan_id
     JOIN pasien p ON p.pasien_id = k.pasien_id
     JOIN polis pl ON pl.polis_id = ka.polis_id
     JOIN asuransi a ON a.asuransi_id = pl.asuransi_id
     ORDER BY ka.klaim_id DESC'
)->fetchAll();

$pageTitle = 'Pengajuan Klaim Asuransi - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Ajukan Klaim Asuransi</div>
      <div class="card-body">
        <form method="POST" action="<?= e(url('kasir/klaim.php')) ?>">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label">Tagihan / Kunjungan Pasien</label>
            <select name="kunjungan_id" id="klaimKunjungan" class="form-select" required>
              <option value="">-- Pilih Kunjungan --</option>
              <?php foreach ($kunjunganOptions as $k): ?>
                <option
                  value="<?= (int)$k['kunjungan_id'] ?>"
                  data-pasien-id="<?= (int)$k['pasien_id'] ?>"
                  data-total="<?= (int)ceil((float)$k['total_tagihan']) ?>"
                  <?= $preselectKunjunganId === (int)$k['kunjungan_id'] ? 'selected' : '' ?>
                >
                  <?= e($k['no_rm'] . ' - ' . $k['pasien_nama'] . ' (' . date('d/m/Y', strtotime($k['tanggal'])) . ' - ' . format_rupiah($k['total_tagihan']) . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Polis Asuransi Pasien</label>
            <select name="polis_id" id="klaimPolis" class="form-select" required>
              <option value="">-- Pilih Polis --</option>
              <?php foreach ($polisOptions as $pl): ?>
                <option value="<?= (int)$pl['polis_id'] ?>" data-pasien-id="<?= (int)$pl['pasien_id'] ?>">
                  <?= e($pl['nama_asuransi'] . ' - ' . $pl['nomor_polis']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="form-text" id="polisHint">Hanya polis milik pasien terpilih yang dapat digunakan.</div>
          </div>
          <div class="mb-3">
            <label class="form-label">Jumlah Klaim (Rp)</label>
            <input type="number" name="jumlah_klaim" id="klaimJumlah" min="1" step="500" class="form-control" required>
          </div>
          <button type="submit" class="btn btn-primary w-100">Ajukan Klaim</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Daftar Pengajuan Klaim Asuransi</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Tgl Ajuan</th>
                <th>Pasien</th>
                <th>Asuransi &amp; Polis</th>
                <th class="text-end">Jumlah Klaim</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($klaimList)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada pengajuan klaim asuransi.</td></tr>
              <?php else: ?>
                <?php foreach ($klaimList as $kl): ?>
                  <tr>
                    <td><?= e(date('d/m/Y', strtotime($kl['tanggal_ajuan']))) ?></td>
                    <td>
                      <div class="fw-semibold"><?= e($kl['pasien_nama']) ?></div>
                      <div class="small text-muted"><?= e($kl['no_rm']) ?></div>
                    </td>
                    <td>
                      <div><?= e($kl['nama_asuransi']) ?></div>
                      <div class="small text-muted"><code><?= e($kl['nomor_polis']) ?></code></div>
                    </td>
                    <td class="text-end fw-semibold"><?= e(format_rupiah($kl['jumlah_klaim'])) ?></td>
                    <td><?= status_badge($kl['status_klaim']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const kunjSelect = document.getElementById('klaimKunjungan');
const polisSelect = document.getElementById('klaimPolis');
const jumlahInput = document.getElementById('klaimJumlah');
const polisHint = document.getElementById('polisHint');

function filterPolisByPasien() {
  const opt = kunjSelect.options[kunjSelect.selectedIndex];
  const pasienId = opt ? opt.dataset.pasienId : '';
  const total = opt ? opt.dataset.total : '';
  if (total && !jumlahInput.value) {
    jumlahInput.value = total;
  }

  let matchCount = 0;
  Array.from(polisSelect.options).forEach((o) => {
    if (!o.value) return;
    const match = !pasienId || o.dataset.pasienId === pasienId;
    o.hidden = !match;
    o.disabled = !match;
    if (match) matchCount++;
  });
  polisSelect.value = '';
  polisHint.textContent = pasienId && matchCount === 0
    ? 'Pasien ini belum memiliki polis asuransi (daftarkan di Resepsionis -> Polis).'
    : 'Pilih polis asuransi milik pasien.';
}

kunjSelect.addEventListener('change', () => {
  jumlahInput.value = '';
  filterPolisByPasien();
});
filterPolisByPasien();
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
