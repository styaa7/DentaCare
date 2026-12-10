<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['dokter']);

$dokterId = (int)($_SESSION['dokter_id'] ?? 0);
if ($dokterId <= 0) {
    set_flash('danger', 'Profil dokter tidak ditemukan untuk akun ini.');
    redirect('logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $kunjunganId = (int)($_POST['kunjungan_id'] ?? 0);
    $st = $pdo->prepare(
        "UPDATE kunjungan SET status = 'diperiksa'
         WHERE kunjungan_id = ? AND dokter_id = ? AND status = 'menunggu'"
    );
    $st->execute([$kunjunganId, $dokterId]);
    redirect('dokter/periksa.php?kunjungan_id=' . $kunjunganId);
}

$tanggal = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    $tanggal = date('Y-m-d');
}

$st = $pdo->prepare(
    "SELECT k.*, p.no_rm, p.nama AS pasien_nama, p.tanggal_lahir, p.telepon
     FROM kunjungan k
     JOIN pasien p ON p.pasien_id = k.pasien_id
     WHERE k.dokter_id = ? AND k.tanggal = ?
       AND k.status IN ('terjadwal', 'menunggu', 'diperiksa', 'menunggu_pembayaran', 'selesai')
     ORDER BY FIELD(k.status, 'diperiksa', 'menunggu', 'terjadwal', 'menunggu_pembayaran', 'selesai'),
              (k.nomor_antrean IS NULL) ASC, k.nomor_antrean ASC, k.jam ASC"
);
$st->execute([$dokterId, $tanggal]);
$antrean = $st->fetchAll();

$pageTitle = 'Antrean Dokter - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h3 class="fw-bold text-teal mb-0"><i class="bi bi-stethoscope me-2"></i>Antrean Pemeriksaan Dokter</h3>
    <div class="text-muted small"><?= e($_SESSION['nama_tampil'] ?? '') ?></div>
  </div>
  <div class="d-flex gap-2">
    <form method="GET" action="<?= e(url('dokter/antrean.php')) ?>" class="d-flex gap-2">
      <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= e($tanggal) ?>">
      <button type="submit" class="btn btn-sm btn-outline-primary">Tampilkan</button>
    </form>
    <a href="<?= e(url('dokter/cari_pasien.php')) ?>" class="btn btn-sm btn-outline-secondary">
      <i class="bi bi-search me-1"></i>Cari Pasien
    </a>
  </div>
</div>

<div class="card">
  <div class="card-header bg-white fw-semibold">
    Daftar Pasien Tanggal <?= e(date('d/m/Y', strtotime($tanggal))) ?>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="text-center">Antrean</th>
            <th>Jam</th>
            <th>Pasien</th>
            <th>No. RM</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($antrean)): ?>
            <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada antrean pasien pada tanggal ini.</td></tr>
          <?php else: ?>
            <?php foreach ($antrean as $row): ?>
              <tr>
                <td class="text-center fw-bold fs-5">
                  <?= $row['nomor_antrean'] ? '#' . (int)$row['nomor_antrean'] : '<span class="text-muted fs-6">-</span>' ?>
                </td>
                <td><?= e(substr($row['jam'], 0, 5)) ?></td>
                <td>
                  <div class="fw-semibold"><?= e($row['pasien_nama']) ?></div>
                  <div class="small text-muted">Lahir: <?= e(date('d/m/Y', strtotime($row['tanggal_lahir']))) ?></div>
                </td>
                <td><?= e($row['no_rm']) ?></td>
                <td><?= status_badge($row['status']) ?></td>
                <td class="text-end">
                  <?php if ($row['status'] === 'menunggu'): ?>
                    <form method="POST" action="<?= e(url('dokter/antrean.php')) ?>" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="kunjungan_id" value="<?= (int)$row['kunjungan_id'] ?>">
                      <button type="submit" class="btn btn-sm btn-primary">Panggil &amp; Periksa</button>
                    </form>
                  <?php elseif ($row['status'] === 'diperiksa'): ?>
                    <a href="<?= e(url('dokter/periksa.php?kunjungan_id=' . (int)$row['kunjungan_id'])) ?>" class="btn btn-sm btn-info text-dark fw-semibold">
                      Lanjutkan Pemeriksaan
                    </a>
                  <?php else: ?>
                    <a href="<?= e(url('dokter/cari_pasien.php?pasien_id=' . (int)$row['pasien_id'])) ?>" class="btn btn-sm btn-outline-secondary">
                      Rekam Medis
                    </a>
                  <?php endif; ?>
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
