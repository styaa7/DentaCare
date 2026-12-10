<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['manajer']);

$statusCountsRaw = $pdo->query(
    'SELECT status, COUNT(*) AS jumlah FROM kunjungan GROUP BY status'
)->fetchAll();
$statusCounts = [];
$totalKunjungan = 0;
foreach ($statusCountsRaw as $r) {
    $statusCounts[$r['status']] = (int)$r['jumlah'];
    $totalKunjungan += (int)$r['jumlah'];
}

$totalNoShow = $statusCounts['tidak_hadir'] ?? 0;
$persenNoShow = $totalKunjungan > 0 ? round(($totalNoShow / $totalKunjungan) * 100, 1) : 0.0;

$todayStatsRaw = $pdo->query(
    'SELECT status, COUNT(*) AS jumlah FROM kunjungan WHERE tanggal = CURDATE() GROUP BY status'
)->fetchAll();
$todayCounts = [];
$totalToday = 0;
foreach ($todayStatsRaw as $r) {
    $todayCounts[$r['status']] = (int)$r['jumlah'];
    $totalToday += (int)$r['jumlah'];
}

$totalPembayaran = (float)$pdo->query('SELECT COALESCE(SUM(jumlah_bayar), 0) FROM pembayaran')->fetchColumn();
$totalKlaimOk    = (float)$pdo->query("SELECT COALESCE(SUM(jumlah_klaim), 0) FROM klaim_asuransi WHERE status_klaim = 'disetujui'")->fetchColumn();
$totalPasien     = (int)$pdo->query('SELECT COUNT(*) FROM pasien')->fetchColumn();
$totalDokter     = (int)$pdo->query('SELECT COUNT(*) FROM dokter')->fetchColumn();

$perDokterHariIni = $pdo->query(
    "SELECT d.nama, d.spesialisasi,
            COUNT(k.kunjungan_id) AS total,
            SUM(CASE WHEN k.status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
            SUM(CASE WHEN k.status = 'diperiksa' THEN 1 ELSE 0 END) AS diperiksa,
            SUM(CASE WHEN k.status = 'menunggu_pembayaran' THEN 1 ELSE 0 END) AS menunggu_bayar,
            SUM(CASE WHEN k.status = 'selesai' THEN 1 ELSE 0 END) AS selesai
     FROM dokter d
     LEFT JOIN kunjungan k ON k.dokter_id = d.dokter_id AND k.tanggal = CURDATE()
     GROUP BY d.dokter_id, d.nama, d.spesialisasi
     ORDER BY d.nama ASC"
)->fetchAll();

$pageTitle = 'Dashboard Manajer - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<h3 class="fw-bold text-teal mb-4"><i class="bi bi-speedometer2 me-2"></i>Dashboard Operasional Manajer</h3>

<div class="row g-3 mb-4">
  <div class="col-md-3">
    <div class="card h-100">
      <div class="card-body">
        <div class="small text-muted">Antrean Aktif Hari Ini</div>
        <div class="fs-2 fw-bold text-teal">
          <?= ($todayCounts['menunggu'] ?? 0) + ($todayCounts['diperiksa'] ?? 0) ?>
        </div>
        <div class="small text-muted">Total kunjungan hari ini: <?= $totalToday ?></div>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card h-100">
      <div class="card-body">
        <div class="small text-muted">Persentase No-Show</div>
        <div class="fs-2 fw-bold text-danger"><?= e((string)$persenNoShow) ?>%</div>
        <div class="small text-muted"><?= $totalNoShow ?> tidak hadir dari <?= $totalKunjungan ?> kunjungan</div>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card h-100">
      <div class="card-body">
        <div class="small text-muted">Pendapatan + Klaim Disetujui</div>
        <div class="fs-4 fw-bold text-success"><?= e(format_rupiah($totalPembayaran + $totalKlaimOk)) ?></div>
        <div class="small text-muted">Bayar: <?= e(format_rupiah($totalPembayaran)) ?> | Klaim: <?= e(format_rupiah($totalKlaimOk)) ?></div>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card h-100">
      <div class="card-body">
        <div class="small text-muted">Pasien &amp; Dokter Terdaftar</div>
        <div class="fs-2 fw-bold"><?= $totalPasien ?> <span class="fs-6 fw-normal text-muted">Pasien</span></div>
        <div class="small text-muted"><?= $totalDokter ?> Dokter Gigi aktif</div>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Ringkasan Antrean per Dokter (Hari Ini)</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Dokter</th>
                <th class="text-center">Menunggu</th>
                <th class="text-center">Diperiksa</th>
                <th class="text-center">Kasir</th>
                <th class="text-center">Selesai</th>
                <th class="text-center">Total</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($perDokterHariIni as $row): ?>
                <tr>
                  <td>
                    <div class="fw-semibold"><?= e($row['nama']) ?></div>
                    <div class="small text-muted"><?= e($row['spesialisasi'] ?: 'Umum') ?></div>
                  </td>
                  <td class="text-center"><?= (int)$row['menunggu'] ?></td>
                  <td class="text-center"><?= (int)$row['diperiksa'] ?></td>
                  <td class="text-center"><?= (int)$row['menunggu_bayar'] ?></td>
                  <td class="text-center"><?= (int)$row['selesai'] ?></td>
                  <td class="text-center fw-bold"><?= (int)$row['total'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Distribusi Status Kunjungan (Keseluruhan)</div>
      <div class="card-body p-0">
        <ul class="list-group list-group-flush">
          <?php foreach (['terjadwal', 'menunggu', 'diperiksa', 'menunggu_pembayaran', 'selesai', 'dibatalkan', 'tidak_hadir'] as $stKey): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center">
              <span><?= status_badge($stKey) ?></span>
              <strong><?= $statusCounts[$stKey] ?? 0 ?></strong>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
