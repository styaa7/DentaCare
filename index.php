<?php
declare(strict_types=1);

require_once __DIR__ . '/middleware/auth.php';

if (is_logged_in()) {
    redirect(dashboard_path_for_role((string)$_SESSION['peran']));
}

$dokterList = $pdo->query(
    "SELECT d.nama, d.spesialisasi,
            GROUP_CONCAT(CONCAT(UPPER(LEFT(j.hari,1)), SUBSTRING(j.hari,2), ' ', TIME_FORMAT(j.jam_mulai,'%H:%i'), '-', TIME_FORMAT(j.jam_selesai,'%H:%i'))
                         ORDER BY FIELD(j.hari,'senin','selasa','rabu','kamis','jumat','sabtu','minggu'), j.jam_mulai SEPARATOR ' | ') AS jadwal
     FROM dokter d
     LEFT JOIN jadwal_praktik j ON j.dokter_id = d.dokter_id
     GROUP BY d.dokter_id, d.nama, d.spesialisasi
     ORDER BY d.nama ASC"
)->fetchAll();

$pageTitle = 'DentaCare - Sistem Informasi Manajemen Klinik Gigi';
require_once __DIR__ . '/includes/header.php';
?>

<section class="hero-section p-4 p-md-5 mb-4 shadow-sm">
  <div class="row align-items-center g-4">
    <div class="col-lg-8">
      <span class="badge bg-light text-teal mb-2">Sistem Informasi Klinik Gigi</span>
      <h1 class="display-6 fw-bold mb-3">Perawatan Gigi Terpadu, Antrean Terstruktur, Rekam Medis Digital</h1>
      <p class="lead mb-4 opacity-90">
        Pesan jadwal konsultasi dokter gigi secara online, pantau antrean secara real-time, hingga kemudahan klaim asuransi dalam satu sistem.
      </p>
      <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('login.php')) ?>" class="btn btn-light text-teal fw-semibold px-4">
          <i class="bi bi-box-arrow-in-right me-1"></i>Masuk Sistem
        </a>
        <a href="<?= e(url('register.php')) ?>" class="btn btn-outline-light px-4">
          <i class="bi bi-person-plus me-1"></i>Daftar Pasien Baru
        </a>
      </div>
    </div>
    <div class="col-lg-4 text-center d-none d-lg-block">
      <i class="bi bi-hospital" style="font-size: 6rem; opacity: 0.9;"></i>
    </div>
  </div>
</section>

<div class="row g-4 mb-4">
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body">
        <div class="text-teal fs-3 mb-2"><i class="bi bi-calendar2-check"></i></div>
        <h5 class="card-title">Booking & Pengingat</h5>
        <p class="card-text text-muted small">Pasien dapat memilih slot dokter aktif tanpa bentrok jadwal dan menerima pengingat H-1/Hari-H.</p>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body">
        <div class="text-teal fs-3 mb-2"><i class="bi bi-clipboard2-pulse"></i></div>
        <h5 class="card-title">EMR & Odontogram FDI</h5>
        <p class="card-text text-muted small">Pencatatan kondisi 32 gigi standar FDI terintegrasi dengan tindakan medis dan resep obat.</p>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body">
        <div class="text-teal fs-3 mb-2"><i class="bi bi-shield-check"></i></div>
        <h5 class="card-title">Kasir & Klaim Asuransi</h5>
        <p class="card-text text-muted small">Perhitungan tagihan otomatis, cetak struk pembayaran, serta pengajuan & verifikasi klaim asuransi.</p>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header bg-white fw-semibold">
    <i class="bi bi-clock-history text-teal me-1"></i> Jadwal Praktik Dokter Gigi
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead class="table-light">
          <tr>
            <th>Dokter</th>
            <th>Spesialisasi</th>
            <th>Jadwal Praktik</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($dokterList)): ?>
            <tr><td colspan="3" class="text-center text-muted py-3">Belum ada data jadwal praktik.</td></tr>
          <?php else: ?>
            <?php foreach ($dokterList as $d): ?>
              <tr>
                <td class="fw-semibold"><?= e($d['nama']) ?></td>
                <td><?= e($d['spesialisasi'] ?: 'Dokter Gigi Umum') ?></td>
                <td class="small text-muted"><?= e($d['jadwal'] ?: 'Belum diatur') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
