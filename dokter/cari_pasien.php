<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['dokter']);

$pasienDetail = null;
$riwayatMedis = [];

if (isset($_GET['pasien_id'])) {
    $pasienId = (int)$_GET['pasien_id'];
    $stP = $pdo->prepare('SELECT * FROM pasien WHERE pasien_id = ? LIMIT 1');
    $stP->execute([$pasienId]);
    $pasienDetail = $stP->fetch() ?: null;

    if ($pasienDetail) {
        $stR = $pdo->prepare(
            'SELECT k.kunjungan_id, k.tanggal, k.jam, k.status, d.nama AS dokter_nama,
                    rm.keluhan, rm.diagnosis, rm.catatan
             FROM kunjungan k
             JOIN dokter d ON d.dokter_id = k.dokter_id
             JOIN rekam_medis rm ON rm.kunjungan_id = k.kunjungan_id
             WHERE k.pasien_id = ?
             ORDER BY k.tanggal DESC, k.jam DESC'
        );
        $stR->execute([$pasienId]);
        $riwayatMedis = $stR->fetchAll();
    }
}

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

$pageTitle = 'Cari Pasien & Riwayat EMR - DentaCare';
$extraScripts = ['assets/js/search_pasien.js'];
require_once dirname(__DIR__) . '/includes/header.php';
?>

<h3 class="fw-bold text-teal mb-4"><i class="bi bi-search me-2"></i>Pencarian Cepat Pasien (EMR)</h3>

<div class="card mb-4">
  <div class="card-body">
    <div class="row align-items-center g-2">
      <div class="col-md-8">
        <input
          type="text"
          id="searchPasienInput"
          class="form-control"
          placeholder="Ketik No. RM (RM-...), NIK (16 digit), atau Nama Pasien..."
          data-api-url="<?= e(url('api/cari_pasien.php')) ?>"
          data-detail-url="<?= e(url('dokter/cari_pasien.php')) ?>"
          autofocus
        >
      </div>
      <div class="col-md-4 text-muted small" id="searchPasienStatus">Memuat data pasien...</div>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>No. RM</th>
          <th>NIK</th>
          <th>Nama</th>
          <th>Tgl Lahir</th>
          <th>Telepon</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody id="searchPasienBody"></tbody>
    </table>
  </div>
</div>

<?php if ($pasienDetail): ?>
  <div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
      <div>
        <strong class="text-teal"><?= e($pasienDetail['nama']) ?></strong>
        <span class="text-muted small ms-2"><?= e($pasienDetail['no_rm']) ?> &bull; NIK: <?= e($pasienDetail['nik']) ?></span>
      </div>
      <span class="badge bg-light text-dark border">Lahir: <?= e(date('d/m/Y', strtotime($pasienDetail['tanggal_lahir']))) ?></span>
    </div>
    <div class="card-body">
      <?php if (empty($riwayatMedis)): ?>
        <p class="text-muted mb-0">Pasien belum memiliki riwayat rekam medis.</p>
      <?php else: ?>
        <div class="d-flex flex-column gap-3">
          <?php foreach ($riwayatMedis as $rm): ?>
            <?php
              $decoded = $rm['catatan'] ? json_decode((string)$rm['catatan'], true) : null;
              $stTindakan->execute([(int)$rm['kunjungan_id']]);
              $tindakanRows = $stTindakan->fetchAll();
              $stResep->execute([(int)$rm['kunjungan_id']]);
              $resepRows = $stResep->fetchAll();
            ?>
            <div class="border rounded p-3 bg-light">
              <div class="d-flex justify-content-between mb-2">
                <strong><?= e(date('d/m/Y', strtotime($rm['tanggal']))) ?> &bull; <?= e($rm['dokter_nama']) ?></strong>
                <?= status_badge($rm['status']) ?>
              </div>
              <p class="mb-1 small"><strong>Keluhan:</strong> <?= e($rm['keluhan']) ?></p>
              <p class="mb-1 small"><strong>Diagnosis:</strong> <?= e($rm['diagnosis'] ?: '-') ?></p>
              <?php if (is_array($decoded)): ?>
                <?php if (!empty($decoded['catatan_dokter'])): ?>
                  <p class="mb-1 small"><strong>Catatan Dokter:</strong> <?= e($decoded['catatan_dokter']) ?></p>
                <?php endif; ?>
                <?php if (!empty($decoded['odontogram']) && is_array($decoded['odontogram'])): ?>
                  <div class="small mb-2">
                    <strong>Temuan Odontogram:</strong>
                    <?php
                      $nonSehat = array_filter($decoded['odontogram'], static fn($v) => $v !== 'sehat');
                      if (empty($nonSehat)) {
                          echo '<span class="text-muted">Semua gigi sehat</span>';
                      } else {
                          foreach ($nonSehat as $g => $stG) {
                              echo '<span class="badge bg-white text-dark border me-1">Gigi ' . e($g) . ': ' . e($stG) . '</span>';
                          }
                      }
                    ?>
                  </div>
                <?php endif; ?>
              <?php endif; ?>
              <?php if (!empty($tindakanRows)): ?>
                <div class="small"><strong>Tindakan:</strong>
                  <?= e(implode(', ', array_map(static fn($t) => $t['nama_tindakan'] . ' (x' . $t['jumlah'] . ')', $tindakanRows))) ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($resepRows)): ?>
                <div class="small"><strong>Resep:</strong>
                  <?= e(implode(', ', array_map(static fn($r) => $r['nama_obat'] . ' ' . $r['jumlah'] . ' ' . $r['satuan'] . ' [' . $r['aturan_pakai'] . ']', $resepRows))) ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
