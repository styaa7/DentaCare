<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['pasien']);

$pasienId = (int)($_SESSION['pasien_id'] ?? 0);
if ($pasienId <= 0) {
    set_flash('danger', 'Profil pasien tidak ditemukan.');
    redirect('logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'batalkan') {
        $kunjunganId = (int)($_POST['kunjungan_id'] ?? 0);
        $st = $pdo->prepare(
            "UPDATE kunjungan SET status = 'dibatalkan' WHERE kunjungan_id = ? AND pasien_id = ? AND status = 'terjadwal'"
        );
        $st->execute([$kunjunganId, $pasienId]);
        if ($st->rowCount() > 0) {
            set_flash('success', 'Janji temu berhasil dibatalkan.');
        } else {
            set_flash('warning', 'Janji temu tidak dapat dibatalkan (hanya status terjadwal yang bisa dibatalkan).');
        }
        redirect('pasien/dashboard.php');
    }

    if ($action === 'update_profil') {
        $telepon = trim((string)($_POST['telepon'] ?? ''));
        $alamat  = trim((string)($_POST['alamat'] ?? ''));
        if ($telepon === '') {
            set_flash('danger', 'Nomor telepon tidak boleh kosong.');
        } else {
            $st = $pdo->prepare('UPDATE pasien SET telepon = ?, alamat = ? WHERE pasien_id = ?');
            $st->execute([$telepon, $alamat !== '' ? $alamat : null, $pasienId]);
            set_flash('success', 'Profil kontak berhasil diperbarui.');
        }
        redirect('pasien/dashboard.php');
    }
}

$stPasien = $pdo->prepare('SELECT * FROM pasien WHERE pasien_id = ? LIMIT 1');
$stPasien->execute([$pasienId]);
$pasien = $stPasien->fetch();

// Pengingat otomatis Hari-H dan H-1 untuk kunjungan berstatus terjadwal
$stReminders = $pdo->prepare(
    "SELECT k.kunjungan_id, k.tanggal, k.jam, d.nama AS dokter_nama, d.spesialisasi,
            DATEDIFF(k.tanggal, CURDATE()) AS selisih_hari
     FROM kunjungan k
     JOIN dokter d ON d.dokter_id = k.dokter_id
     WHERE k.pasien_id = ?
       AND k.status = 'terjadwal'
       AND k.tanggal BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 1 DAY)
     ORDER BY k.tanggal ASC, k.jam ASC"
);
$stReminders->execute([$pasienId]);
$reminders = $stReminders->fetchAll();

$stAktif = $pdo->prepare(
    "SELECT k.*, d.nama AS dokter_nama, d.spesialisasi
     FROM kunjungan k
     JOIN dokter d ON d.dokter_id = k.dokter_id
     WHERE k.pasien_id = ?
       AND k.status IN ('terjadwal', 'menunggu', 'diperiksa', 'menunggu_pembayaran')
     ORDER BY k.tanggal ASC, k.jam ASC"
);
$stAktif->execute([$pasienId]);
$kunjunganAktif = $stAktif->fetchAll();

$pageTitle = 'Dashboard Pasien - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <div>
    <h3 class="fw-bold mb-0 text-teal">Halo, <?= e($pasien['nama'] ?? '') ?></h3>
    <div class="text-muted small">No. Rekam Medis: <strong><?= e($pasien['no_rm'] ?? '-') ?></strong> &bull; NIK: <?= e($pasien['nik'] ?? '-') ?></div>
  </div>
  <a href="<?= e(url('pasien/booking.php')) ?>" class="btn btn-primary">
    <i class="bi bi-calendar-plus me-1"></i>Booking Jadwal Baru
  </a>
</div>

<?php if (!empty($reminders)): ?>
  <?php foreach ($reminders as $rem): ?>
    <div class="alert alert-info border-start border-4 border-info shadow-sm d-flex align-items-center gap-3">
      <i class="bi bi-bell-fill fs-3 text-info"></i>
      <div>
        <div class="fw-bold">
          <?= (int)$rem['selisih_hari'] === 0 ? 'Pengingat Jadwal Hari Ini (Hari-H)' : 'Pengingat Jadwal Besok (H-1)' ?>
        </div>
        <div class="small">
          Anda memiliki janji temu dengan <strong><?= e($rem['dokter_nama']) ?></strong>
          pada <strong><?= e(date('d/m/Y', strtotime($rem['tanggal']))) ?></strong> pukul <strong><?= e(substr($rem['jam'], 0, 5)) ?> WIB</strong>.
          Harap datang 15 menit lebih awal untuk check-in di resepsionis.
        </div>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-calendar-event me-1 text-teal"></i> Janji Temu & Kunjungan Aktif</span>
        <a href="<?= e(url('pasien/riwayat.php')) ?>" class="btn btn-sm btn-outline-secondary">Lihat Semua Riwayat</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Tanggal & Jam</th>
                <th>Dokter</th>
                <th class="text-center">Antrean</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($kunjunganAktif)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada janji temu aktif.</td></tr>
              <?php else: ?>
                <?php foreach ($kunjunganAktif as $k): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e(date('d/m/Y', strtotime($k['tanggal']))) ?></div>
                      <div class="small text-muted"><?= e(substr($k['jam'], 0, 5)) ?> WIB</div>
                    </td>
                    <td>
                      <div><?= e($k['dokter_nama']) ?></div>
                      <div class="small text-muted"><?= e($k['spesialisasi'] ?: 'Umum') ?></div>
                    </td>
                    <td class="text-center fw-bold">
                      <?= $k['nomor_antrean'] ? '#' . (int)$k['nomor_antrean'] : '<span class="text-muted">-</span>' ?>
                    </td>
                    <td><?= status_badge($k['status']) ?></td>
                    <td class="text-end">
                      <?php if ($k['status'] === 'terjadwal'): ?>
                        <form method="POST" action="<?= e(url('pasien/dashboard.php')) ?>" class="d-inline" onsubmit="return confirm('Batalkan janji temu ini?')">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="batalkan">
                          <input type="hidden" name="kunjungan_id" value="<?= (int)$k['kunjungan_id'] ?>">
                          <button type="submit" class="btn btn-sm btn-outline-danger">Batalkan</button>
                        </form>
                      <?php else: ?>
                        <span class="text-muted small">-</span>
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
  </div>

  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-person-lines-fill me-1 text-teal"></i> Profil Kontak Saya</div>
      <div class="card-body">
        <form method="POST" action="<?= e(url('pasien/dashboard.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_profil">
          <div class="mb-2">
            <label class="form-label small text-muted">Tanggal Lahir</label>
            <input type="text" class="form-control form-control-sm" value="<?= e(date('d/m/Y', strtotime($pasien['tanggal_lahir']))) ?>" disabled>
          </div>
          <div class="mb-2">
            <label class="form-label small">No. Telepon / WA</label>
            <input type="text" name="telepon" class="form-control form-control-sm" value="<?= e($pasien['telepon'] ?? '') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label small">Alamat</label>
            <textarea name="alamat" class="form-control form-control-sm" rows="2"><?= e($pasien['alamat'] ?? '') ?></textarea>
          </div>
          <button type="submit" class="btn btn-outline-primary btn-sm w-100">Simpan Kontak</button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
