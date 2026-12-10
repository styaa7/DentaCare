<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_once dirname(__DIR__) . '/includes/billing_helper.php';
require_role(['kasir']);

$filterStatus = trim((string)($_GET['status'] ?? 'belum_lunas'));

$rows = $pdo->query(
    "SELECT k.kunjungan_id, k.tanggal, k.jam, k.status,
            p.no_rm, p.nama AS pasien_nama, d.nama AS dokter_nama,
            t.tagihan_id, t.tanggal_terbit,
            COALESCE((SELECT SUM(dt.jumlah * dt.harga_satuan) FROM detail_tindakan dt WHERE dt.kunjungan_id = k.kunjungan_id), 0) AS total_tindakan,
            COALESCE((SELECT SUM(r.jumlah * o.harga) FROM resep r JOIN obat o ON o.obat_id = r.obat_id WHERE r.kunjungan_id = k.kunjungan_id), 0) AS total_obat,
            COALESCE((SELECT SUM(pb.jumlah_bayar) FROM pembayaran pb WHERE pb.tagihan_id = t.tagihan_id), 0) AS total_bayar,
            COALESCE((SELECT SUM(ka.jumlah_klaim) FROM klaim_asuransi ka WHERE ka.tagihan_id = t.tagihan_id AND ka.status_klaim = 'disetujui'), 0) AS total_klaim_ok,
            (SELECT ka.status_klaim FROM klaim_asuransi ka WHERE ka.tagihan_id = t.tagihan_id ORDER BY ka.klaim_id DESC LIMIT 1) AS status_klaim_terakhir
     FROM kunjungan k
     JOIN pasien p ON p.pasien_id = k.pasien_id
     JOIN dokter d ON d.dokter_id = k.dokter_id
     LEFT JOIN tagihan t ON t.kunjungan_id = k.kunjungan_id
     WHERE k.status IN ('menunggu_pembayaran', 'selesai') OR t.tagihan_id IS NOT NULL
     ORDER BY FIELD(k.status, 'menunggu_pembayaran', 'selesai'), k.tanggal DESC, k.jam DESC"
)->fetchAll();

$filtered = array_filter($rows, static function (array $r) use ($filterStatus): bool {
    $total = (float)$r['total_tindakan'] + (float)$r['total_obat'];
    $tertutup = (float)$r['total_bayar'] + (float)$r['total_klaim_ok'];
    $isLunas = ($r['status'] === 'selesai') && ($tertutup >= $total);
    if ($filterStatus === 'belum_lunas') {
        return !$isLunas;
    }
    if ($filterStatus === 'lunas') {
        return $isLunas;
    }
    return true;
});

$pageTitle = 'Kasir & Daftar Tagihan - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <h3 class="fw-bold text-teal mb-0"><i class="bi bi-cash-coin me-2"></i>Kasir &amp; Daftar Tagihan</h3>
  <div class="btn-group btn-group-sm">
    <a href="<?= e(url('kasir/tagihan.php?status=belum_lunas')) ?>" class="btn <?= $filterStatus === 'belum_lunas' ? 'btn-primary' : 'btn-outline-primary' ?>">Belum Lunas</a>
    <a href="<?= e(url('kasir/tagihan.php?status=lunas')) ?>" class="btn <?= $filterStatus === 'lunas' ? 'btn-primary' : 'btn-outline-primary' ?>">Lunas</a>
    <a href="<?= e(url('kasir/tagihan.php?status=semua')) ?>" class="btn <?= $filterStatus === 'semua' ? 'btn-primary' : 'btn-outline-primary' ?>">Semua</a>
  </div>
</div>

<div class="card">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Tanggal</th>
            <th>Pasien</th>
            <th>Dokter</th>
            <th class="text-end">Total Tagihan</th>
            <th class="text-end">Terbayar + Klaim</th>
            <th class="text-end">Sisa</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($filtered)): ?>
            <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada data tagihan untuk filter ini.</td></tr>
          <?php else: ?>
            <?php foreach ($filtered as $r): ?>
              <?php
                $total    = (float)$r['total_tindakan'] + (float)$r['total_obat'];
                $tertutup = (float)$r['total_bayar'] + (float)$r['total_klaim_ok'];
                $sisa     = max(0.0, $total - $tertutup);
              ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= e(date('d/m/Y', strtotime($r['tanggal']))) ?></div>
                  <div class="small text-muted"><?= e(substr($r['jam'], 0, 5)) ?></div>
                </td>
                <td>
                  <div class="fw-semibold"><?= e($r['pasien_nama']) ?></div>
                  <div class="small text-muted"><?= e($r['no_rm']) ?></div>
                </td>
                <td><?= e($r['dokter_nama']) ?></td>
                <td class="text-end fw-semibold"><?= e(format_rupiah($total)) ?></td>
                <td class="text-end text-success"><?= e(format_rupiah($tertutup)) ?></td>
                <td class="text-end fw-bold <?= $sisa > 0 ? 'text-danger' : 'text-success' ?>">
                  <?= e(format_rupiah($sisa)) ?>
                </td>
                <td>
                  <?= status_badge($r['status']) ?>
                  <?php if ($r['status_klaim_terakhir']): ?>
                    <div class="mt-1 small">Klaim: <?= status_badge($r['status_klaim_terakhir']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <div class="d-flex justify-content-end gap-1 flex-wrap">
                    <a href="<?= e(url('kasir/bayar.php?kunjungan_id=' . (int)$r['kunjungan_id'])) ?>" class="btn btn-sm btn-primary">
                      <?= $sisa > 0 || $r['status'] === 'menunggu_pembayaran' ? 'Bayar' : 'Detail' ?>
                    </a>
                    <?php if ($r['status'] === 'menunggu_pembayaran' && $sisa > 0): ?>
                      <a href="<?= e(url('kasir/klaim.php?kunjungan_id=' . (int)$r['kunjungan_id'])) ?>" class="btn btn-sm btn-outline-warning">Klaim</a>
                    <?php endif; ?>
                    <?php if (!empty($r['tagihan_id'])): ?>
                      <a href="<?= e(url('kasir/struk.php?kunjungan_id=' . (int)$r['kunjungan_id'])) ?>" class="btn btn-sm btn-outline-secondary">Struk</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
