<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['pasien']);

$pasienId = (int)($_SESSION['pasien_id'] ?? 0);

$st = $pdo->prepare(
    "SELECT k.*, d.nama AS dokter_nama, d.spesialisasi,
            rm.keluhan, rm.diagnosis, rm.catatan,
            t.tagihan_id,
            COALESCE((SELECT SUM(dt.jumlah * dt.harga_satuan) FROM detail_tindakan dt WHERE dt.kunjungan_id = k.kunjungan_id), 0) AS total_tindakan,
            COALESCE((SELECT SUM(r.jumlah * o.harga) FROM resep r JOIN obat o ON o.obat_id = r.obat_id WHERE r.kunjungan_id = k.kunjungan_id), 0) AS total_obat,
            COALESCE((SELECT SUM(pb.jumlah_bayar) FROM pembayaran pb WHERE pb.tagihan_id = t.tagihan_id), 0) AS total_bayar,
            COALESCE((SELECT SUM(ka.jumlah_klaim) FROM klaim_asuransi ka WHERE ka.tagihan_id = t.tagihan_id AND ka.status_klaim = 'disetujui'), 0) AS total_klaim
     FROM kunjungan k
     JOIN dokter d ON d.dokter_id = k.dokter_id
     LEFT JOIN rekam_medis rm ON rm.kunjungan_id = k.kunjungan_id
     LEFT JOIN tagihan t ON t.kunjungan_id = k.kunjungan_id
     WHERE k.pasien_id = ?
     ORDER BY k.tanggal DESC, k.jam DESC"
);
$st->execute([$pasienId]);
$riwayat = $st->fetchAll();

$stTindakan = $pdo->prepare(
    'SELECT td.nama_tindakan, dt.jumlah, dt.harga_satuan
     FROM detail_tindakan dt
     JOIN tindakan td ON td.tindakan_id = dt.tindakan_id
     WHERE dt.kunjungan_id = ?'
);
$stResep = $pdo->prepare(
    'SELECT o.nama_obat, o.satuan, r.jumlah, r.aturan_pakai
     FROM resep r
     JOIN obat o ON o.obat_id = r.obat_id
     WHERE r.kunjungan_id = ?'
);

$pageTitle = 'Riwayat Medis & Tagihan - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<h3 class="fw-bold text-teal mb-4"><i class="bi bi-journal-medical me-2"></i>Riwayat Kunjungan & Rekam Medis</h3>

<?php if (empty($riwayat)): ?>
  <div class="card"><div class="card-body text-center text-muted py-4">Belum ada riwayat kunjungan.</div></div>
<?php else: ?>
  <div class="d-flex flex-column gap-3">
    <?php foreach ($riwayat as $row): ?>
      <?php
        $totalTagihan = (float)$row['total_tindakan'] + (float)$row['total_obat'];
        $totalTerbayar = (float)$row['total_bayar'] + (float)$row['total_klaim'];
        $decodedNote = $row['catatan'] ? json_decode((string)$row['catatan'], true) : null;

        $stTindakan->execute([(int)$row['kunjungan_id']]);
        $listTindakan = $stTindakan->fetchAll();

        $stResep->execute([(int)$row['kunjungan_id']]);
        $listResep = $stResep->fetchAll();
      ?>
      <div class="card">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <strong><?= e(date('d/m/Y', strtotime($row['tanggal']))) ?> &bull; <?= e(substr($row['jam'], 0, 5)) ?> WIB</strong>
            <span class="text-muted ms-2"><?= e($row['dokter_nama']) ?></span>
          </div>
          <div class="d-flex align-items-center gap-2">
            <?php if ($row['nomor_antrean']): ?>
              <span class="badge bg-light text-dark border">Antrean #<?= (int)$row['nomor_antrean'] ?></span>
            <?php endif; ?>
            <?= status_badge($row['status']) ?>
          </div>
        </div>
        <div class="card-body">
          <?php if ($row['keluhan']): ?>
            <div class="row g-3">
              <div class="col-md-6">
                <div class="small text-muted">Keluhan & Diagnosis</div>
                <p class="mb-1"><strong>Keluhan:</strong> <?= e($row['keluhan']) ?></p>
                <p class="mb-1"><strong>Diagnosis:</strong> <?= e($row['diagnosis'] ?: '-') ?></p>
                <?php if (is_array($decodedNote)): ?>
                  <?php if (!empty($decodedNote['catatan_dokter'])): ?>
                    <p class="mb-1"><strong>Catatan Dokter:</strong> <?= e($decodedNote['catatan_dokter']) ?></p>
                  <?php endif; ?>
                  <?php if (!empty($decodedNote['odontogram']) && is_array($decodedNote['odontogram'])): ?>
                    <div class="mt-2">
                      <span class="small fw-semibold">Odontogram:</span>
                      <div class="d-flex flex-wrap gap-1 mt-1">
                        <?php foreach ($decodedNote['odontogram'] as $gigi => $kondisi): ?>
                          <?php if ($kondisi !== 'sehat'): ?>
                            <span class="badge bg-light text-dark border">Gigi <?= e($gigi) ?>: <?= e($kondisi) ?></span>
                          <?php endif; ?>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endif; ?>
                <?php elseif ($row['catatan']): ?>
                  <p class="mb-0"><strong>Catatan:</strong> <?= e($row['catatan']) ?></p>
                <?php endif; ?>
              </div>
              <div class="col-md-6">
                <?php if (!empty($listTindakan)): ?>
                  <div class="small text-muted mb-1">Tindakan Medis</div>
                  <ul class="small ps-3 mb-2">
                    <?php foreach ($listTindakan as $t): ?>
                      <li><?= e($t['nama_tindakan']) ?> (&times;<?= (int)$t['jumlah'] ?>) &mdash; <?= e(format_rupiah((float)$t['harga_satuan'] * (int)$t['jumlah'])) ?></li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
                <?php if (!empty($listResep)): ?>
                  <div class="small text-muted mb-1">Resep Obat</div>
                  <ul class="small ps-3 mb-2">
                    <?php foreach ($listResep as $r): ?>
                      <li><?= e($r['nama_obat']) ?> (<?= (int)$r['jumlah'] ?> <?= e($r['satuan']) ?>) &mdash; <em><?= e($r['aturan_pakai']) ?></em></li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
                <?php if ($totalTagihan > 0): ?>
                  <div class="border-top pt-2 mt-2 d-flex justify-content-between align-items-center small">
                    <span>Total Biaya: <strong><?= e(format_rupiah($totalTagihan)) ?></strong></span>
                    <span>Terbayar/Klaim: <strong><?= e(format_rupiah($totalTerbayar)) ?></strong></span>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          <?php else: ?>
            <div class="text-muted small">Belum ada catatan pemeriksaan medis untuk kunjungan ini.</div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
