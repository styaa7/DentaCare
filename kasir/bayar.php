<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_once dirname(__DIR__) . '/includes/billing_helper.php';
require_role(['kasir']);

$kunjunganId = (int)($_GET['kunjungan_id'] ?? $_POST['kunjungan_id'] ?? 0);
$summary = $kunjunganId > 0 ? get_kunjungan_billing_summary($pdo, $kunjunganId) : null;

if (!$summary) {
    set_flash('warning', 'Data kunjungan untuk tagihan tidak ditemukan.');
    redirect('kasir/tagihan.php');
}

$allowedMetode = ['tunai', 'transfer', 'debit'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? 'bayar');

    if ($action === 'selesaikan_nol') {
        if ($summary['total_tagihan'] <= 0) {
            try {
                $pdo->beginTransaction();
                ensure_tagihan_exists($pdo, $kunjunganId);
                sync_kunjungan_lunas($pdo, $kunjunganId);
                $pdo->commit();
                set_flash('success', 'Tagihan Rp 0 telah ditandai selesai.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('danger', 'Gagal memproses tagihan.');
            }
        }
        redirect('kasir/bayar.php?kunjungan_id=' . $kunjunganId);
    }

    if ($action === 'bayar') {
        $jumlahBayar = (float)($_POST['jumlah_bayar'] ?? 0);
        $metode      = trim((string)($_POST['metode'] ?? ''));

        if ($jumlahBayar <= 0 || !in_array($metode, $allowedMetode, true)) {
            set_flash('danger', 'Nominal pembayaran harus > 0 dan metode wajib valid.');
            redirect('kasir/bayar.php?kunjungan_id=' . $kunjunganId);
        }

        try {
            $pdo->beginTransaction();
            $tagihanId = ensure_tagihan_exists($pdo, $kunjunganId);

            $pdo->prepare('INSERT INTO pembayaran (tagihan_id, tanggal_bayar, jumlah_bayar, metode) VALUES (?, CURDATE(), ?, ?)')
                ->execute([$tagihanId, $jumlahBayar, $metode]);

            $lunas = sync_kunjungan_lunas($pdo, $kunjunganId);
            $pdo->commit();

            set_flash('success', $lunas
                ? 'Pembayaran dicatat dan kunjungan telah LUNAS (status: selesai).'
                : 'Pembayaran parsial berhasil dicatat.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal menyimpan pembayaran.');
        }
        redirect('kasir/bayar.php?kunjungan_id=' . $kunjunganId);
    }
}

$kunj = $summary['kunjungan'];
$pageTitle = 'Pembayaran Tagihan - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h3 class="fw-bold text-teal mb-0"><i class="bi bi-receipt me-2"></i>Rincian &amp; Pembayaran Tagihan</h3>
    <div class="text-muted small">
      Pasien: <strong><?= e($kunj['pasien_nama']) ?></strong> (<?= e($kunj['no_rm']) ?>) &bull; Dokter: <?= e($kunj['dokter_nama']) ?>
    </div>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(url('kasir/tagihan.php')) ?>" class="btn btn-outline-secondary btn-sm">Kembali</a>
    <?php if (!empty($kunj['tagihan_id'])): ?>
      <a href="<?= e(url('kasir/struk.php?kunjungan_id=' . $kunjunganId)) ?>" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-printer me-1"></i>Cetak Struk
      </a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card mb-4">
      <div class="card-header bg-white fw-semibold d-flex justify-content-between">
        <span>Rincian Biaya Tindakan &amp; Obat</span>
        <?= status_badge($kunj['status']) ?>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Item</th>
                <th class="text-center">Qty</th>
                <th class="text-end">Harga Satuan</th>
                <th class="text-end">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($summary['tindakan_items'] as $t): ?>
                <tr>
                  <td><span class="badge bg-info-subtle text-info-emphasis me-1">Tindakan</span> <?= e($t['nama_tindakan']) ?></td>
                  <td class="text-center"><?= (int)$t['jumlah'] ?></td>
                  <td class="text-end"><?= e(format_rupiah($t['harga_satuan'])) ?></td>
                  <td class="text-end fw-semibold"><?= e(format_rupiah($t['subtotal'])) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php foreach ($summary['resep_items'] as $r): ?>
                <tr>
                  <td><span class="badge bg-success-subtle text-success-emphasis me-1">Obat</span> <?= e($r['nama_obat']) ?></td>
                  <td class="text-center"><?= (int)$r['jumlah'] ?> <?= e($r['satuan']) ?></td>
                  <td class="text-end"><?= e(format_rupiah($r['harga'])) ?></td>
                  <td class="text-end fw-semibold"><?= e(format_rupiah($r['subtotal'])) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($summary['tindakan_items']) && empty($summary['resep_items'])): ?>
                <tr><td colspan="4" class="text-center text-muted py-3">Belum ada rincian tindakan maupun resep.</td></tr>
              <?php endif; ?>
            </tbody>
            <tfoot class="table-light">
              <tr>
                <th colspan="3" class="text-end">Total Tagihan</th>
                <th class="text-end"><?= e(format_rupiah($summary['total_tagihan'])) ?></th>
              </tr>
              <tr>
                <td colspan="3" class="text-end text-success">Total Pembayaran Langsung</td>
                <td class="text-end text-success"><?= e(format_rupiah($summary['total_bayar'])) ?></td>
              </tr>
              <tr>
                <td colspan="3" class="text-end text-primary">Total Klaim Asuransi Disetujui</td>
                <td class="text-end text-primary"><?= e(format_rupiah($summary['total_klaim_ok'])) ?></td>
              </tr>
              <tr>
                <th colspan="3" class="text-end">Sisa Tagihan</th>
                <th class="text-end <?= $summary['sisa_tagihan'] > 0 ? 'text-danger' : 'text-success' ?>">
                  <?= e(format_rupiah($summary['sisa_tagihan'])) ?>
                </th>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header bg-white fw-semibold">Riwayat Pembayaran &amp; Klaim</div>
      <div class="card-body">
        <?php if (empty($summary['pembayaran_items']) && empty($summary['klaim_items'])): ?>
          <p class="text-muted small mb-0">Belum ada pembayaran atau pengajuan klaim.</p>
        <?php else: ?>
          <?php if (!empty($summary['pembayaran_items'])): ?>
            <div class="small fw-semibold mb-1">Pembayaran:</div>
            <ul class="small ps-3 mb-2">
              <?php foreach ($summary['pembayaran_items'] as $pb): ?>
                <li><?= e(date('d/m/Y', strtotime($pb['tanggal_bayar']))) ?> &mdash; <strong><?= e(format_rupiah($pb['jumlah_bayar'])) ?></strong> (<?= e(strtoupper($pb['metode'])) ?>)</li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php if (!empty($summary['klaim_items'])): ?>
            <div class="small fw-semibold mb-1">Klaim Asuransi:</div>
            <ul class="small ps-3 mb-0">
              <?php foreach ($summary['klaim_items'] as $kl): ?>
                <li><?= e($kl['nama_asuransi']) ?> (<?= e($kl['nomor_polis']) ?>) &mdash; <?= e(format_rupiah($kl['jumlah_klaim'])) ?> <?= status_badge($kl['status_klaim']) ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Input Pembayaran</div>
      <div class="card-body">
        <?php if ($summary['sisa_tagihan'] <= 0 && $kunj['status'] === 'selesai'): ?>
          <div class="alert alert-success mb-0">
            <i class="bi bi-check-circle-fill me-1"></i> Tagihan ini sudah <strong>LUNAS</strong>.
          </div>
        <?php elseif ($summary['total_tagihan'] <= 0): ?>
          <p class="small text-muted">Total tagihan Rp 0. Terbitkan tagihan dan selesaikan kunjungan.</p>
          <form method="POST" action="<?= e(url('kasir/bayar.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="kunjungan_id" value="<?= $kunjunganId ?>">
            <input type="hidden" name="action" value="selesaikan_nol">
            <button type="submit" class="btn btn-success w-100">Tandai Selesai (Rp 0)</button>
          </form>
        <?php else: ?>
          <form method="POST" action="<?= e(url('kasir/bayar.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="kunjungan_id" value="<?= $kunjunganId ?>">
            <input type="hidden" name="action" value="bayar">
            <div class="mb-3">
              <label class="form-label">Jumlah Bayar (Rp)</label>
              <input type="number" name="jumlah_bayar" min="1" step="500" class="form-control" value="<?= e((string)(int)ceil($summary['sisa_tagihan'])) ?>" required>
              <div class="form-text">Sisa tagihan saat ini: <?= e(format_rupiah($summary['sisa_tagihan'])) ?></div>
            </div>
            <div class="mb-3">
              <label class="form-label">Metode Pembayaran</label>
              <select name="metode" class="form-select" required>
                <option value="tunai">Tunai</option>
                <option value="transfer">Transfer</option>
                <option value="debit">Debit</option>
              </select>
            </div>
            <button type="submit" class="btn btn-primary w-100 mb-2">Catat Pembayaran</button>
          </form>
          <a href="<?= e(url('kasir/klaim.php?kunjungan_id=' . $kunjunganId)) ?>" class="btn btn-outline-warning w-100">
            Ajukan Klaim Asuransi untuk Tagihan Ini
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
