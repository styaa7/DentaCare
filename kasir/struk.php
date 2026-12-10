<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_once dirname(__DIR__) . '/includes/billing_helper.php';
require_role(['kasir', 'pasien']);

$kunjunganId = (int)($_GET['kunjungan_id'] ?? 0);
$summary = $kunjunganId > 0 ? get_kunjungan_billing_summary($pdo, $kunjunganId) : null;

if (!$summary) {
    set_flash('warning', 'Struk tidak ditemukan.');
    redirect(dashboard_path_for_role((string)$_SESSION['peran']));
}

$kunj = $summary['kunjungan'];
if ($_SESSION['peran'] === 'pasien' && (int)$kunj['pasien_id'] !== (int)($_SESSION['pasien_id'] ?? 0)) {
    require_role(['kasir']); // memicu 403 akses ditolak
}

$pageTitle = 'Struk Pembayaran #' . $kunjunganId . ' - DentaCare';
$includePrintCss = true;
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
  <a href="<?= e(url($_SESSION['peran'] === 'kasir' ? 'kasir/tagihan.php' : 'pasien/riwayat.php')) ?>" class="btn btn-outline-secondary btn-sm">Kembali</a>
  <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">
    <i class="bi bi-printer me-1"></i>Cetak Struk
  </button>
</div>

<div class="card mx-auto" style="max-width: 720px;">
  <div class="card-body p-4">
    <div class="text-center border-bottom pb-3 mb-3">
      <h4 class="fw-bold mb-0 text-teal">Klinik Gigi DentaCare</h4>
      <div class="small text-muted">Struk Rincian Biaya &amp; Pembayaran Resmi</div>
    </div>

    <div class="row small mb-3">
      <div class="col-6">
        <div><strong>No. Tagihan:</strong> <?= !empty($kunj['tagihan_id']) ? 'INV-' . str_pad((string)$kunj['tagihan_id'], 5, '0', STR_PAD_LEFT) : '-' ?></div>
        <div><strong>Pasien:</strong> <?= e($kunj['pasien_nama']) ?> (<?= e($kunj['no_rm']) ?>)</div>
      </div>
      <div class="col-6 text-end">
        <div><strong>Tanggal Kunjungan:</strong> <?= e(date('d/m/Y', strtotime($kunj['tanggal']))) ?></div>
        <div><strong>Dokter:</strong> <?= e($kunj['dokter_nama']) ?></div>
      </div>
    </div>

    <table class="table table-sm table-bordered mb-3">
      <thead class="table-light">
        <tr>
          <th>Deskripsi</th>
          <th class="text-center">Qty</th>
          <th class="text-end">Harga</th>
          <th class="text-end">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($summary['tindakan_items'] as $t): ?>
          <tr>
            <td><?= e($t['nama_tindakan']) ?></td>
            <td class="text-center"><?= (int)$t['jumlah'] ?></td>
            <td class="text-end"><?= e(format_rupiah($t['harga_satuan'])) ?></td>
            <td class="text-end"><?= e(format_rupiah($t['subtotal'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php foreach ($summary['resep_items'] as $r): ?>
          <tr>
            <td><?= e($r['nama_obat']) ?> (<?= e($r['satuan']) ?>)</td>
            <td class="text-center"><?= (int)$r['jumlah'] ?></td>
            <td class="text-end"><?= e(format_rupiah($r['harga'])) ?></td>
            <td class="text-end"><?= e(format_rupiah($r['subtotal'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="3" class="text-end">Total Tagihan</th>
          <th class="text-end"><?= e(format_rupiah($summary['total_tagihan'])) ?></th>
        </tr>
        <tr>
          <td colspan="3" class="text-end">Total Dibayar Langsung</td>
          <td class="text-end"><?= e(format_rupiah($summary['total_bayar'])) ?></td>
        </tr>
        <tr>
          <td colspan="3" class="text-end">Klaim Asuransi Disetujui</td>
          <td class="text-end"><?= e(format_rupiah($summary['total_klaim_ok'])) ?></td>
        </tr>
        <tr>
          <th colspan="3" class="text-end">Sisa Tagihan</th>
          <th class="text-end"><?= e(format_rupiah($summary['sisa_tagihan'])) ?></th>
        </tr>
      </tfoot>
    </table>

    <div class="d-flex justify-content-between align-items-center small text-muted border-top pt-3">
      <span>Status: <strong><?= e($summary['sisa_tagihan'] <= 0 ? 'LUNAS' : 'BELUM LUNAS') ?></strong></span>
      <span>Dicetak pada <?= date('d/m/Y H:i') ?></span>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
