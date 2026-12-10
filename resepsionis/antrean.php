<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['resepsionis']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'checkin') {
        $kunjunganId = (int)($_POST['kunjungan_id'] ?? 0);
        try {
            $pdo->beginTransaction();
            $stCek = $pdo->prepare("SELECT kunjungan_id, tanggal, status FROM kunjungan WHERE kunjungan_id = ? LIMIT 1 FOR UPDATE");
            $stCek->execute([$kunjunganId]);
            $kunj = $stCek->fetch();

            if (!$kunj || $kunj['status'] !== 'terjadwal') {
                $pdo->rollBack();
                set_flash('warning', 'Hanya kunjungan berstatus terjadwal yang bisa check-in.');
                redirect('resepsionis/antrean.php');
            }

            $stMax = $pdo->prepare('SELECT COALESCE(MAX(nomor_antrean), 0) + 1 FROM kunjungan WHERE tanggal = ? FOR UPDATE');
            $stMax->execute([$kunj['tanggal']]);
            $nextNo = (int)$stMax->fetchColumn();

            $pdo->prepare("UPDATE kunjungan SET nomor_antrean = ?, status = 'menunggu' WHERE kunjungan_id = ?")
                ->execute([$nextNo, $kunjunganId]);
            $pdo->commit();
            set_flash('success', "Check-in berhasil. Nomor antrean: #{$nextNo}.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal melakukan check-in.');
        }
        redirect('resepsionis/antrean.php');
    }

    if ($action === 'tidak_hadir') {
        $kunjunganId = (int)($_POST['kunjungan_id'] ?? 0);
        $st = $pdo->prepare("UPDATE kunjungan SET status = 'tidak_hadir' WHERE kunjungan_id = ? AND status = 'terjadwal'");
        $st->execute([$kunjunganId]);
        set_flash($st->rowCount() > 0 ? 'info' : 'warning', $st->rowCount() > 0 ? 'Pasien ditandai tidak hadir.' : 'Status kunjungan sudah berubah.');
        redirect('resepsionis/antrean.php');
    }

    if ($action === 'walkin_existing') {
        $pasienId = (int)($_POST['pasien_id'] ?? 0);
        $dokterId = (int)($_POST['dokter_id'] ?? 0);
        if ($pasienId <= 0 || $dokterId <= 0) {
            set_flash('danger', 'Pilih pasien dan dokter untuk antrean walk-in.');
            redirect('resepsionis/antrean.php');
        }
        try {
            $pdo->beginTransaction();
            $today = date('Y-m-d');
            $stMax = $pdo->prepare('SELECT COALESCE(MAX(nomor_antrean), 0) + 1 FROM kunjungan WHERE tanggal = ? FOR UPDATE');
            $stMax->execute([$today]);
            $nextNo = (int)$stMax->fetchColumn();

            $pdo->prepare(
                "INSERT INTO kunjungan (pasien_id, dokter_id, tanggal, jam, nomor_antrean, status)
                 VALUES (?, ?, ?, ?, ?, 'menunggu')"
            )->execute([$pasienId, $dokterId, $today, date('H:i:00'), $nextNo]);
            $pdo->commit();
            set_flash('success', "Pasien walk-in masuk antrean #{$nextNo}.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal mendaftarkan walk-in.');
        }
        redirect('resepsionis/antrean.php');
    }

    if ($action === 'walkin_new') {
        $dokterId     = (int)($_POST['dokter_id'] ?? 0);
        $nama         = trim((string)($_POST['nama'] ?? ''));
        $nik          = trim((string)($_POST['nik'] ?? ''));
        $tanggalLahir = trim((string)($_POST['tanggal_lahir'] ?? ''));
        $telepon      = trim((string)($_POST['telepon'] ?? ''));
        $alamat       = trim((string)($_POST['alamat'] ?? ''));

        if ($dokterId <= 0 || $nama === '' || !preg_match('/^\d{16}$/', $nik) || $tanggalLahir === '' || $telepon === '') {
            set_flash('danger', 'Lengkapi data pasien baru (NIK wajib 16 digit) dan pilih dokter.');
            redirect('resepsionis/antrean.php');
        }

        try {
            $pdo->beginTransaction();

            $prefix = 'RM-' . date('Ymd') . '-';
            $stLastRm = $pdo->prepare('SELECT no_rm FROM pasien WHERE no_rm LIKE ? ORDER BY no_rm DESC LIMIT 1 FOR UPDATE');
            $stLastRm->execute([$prefix . '%']);
            $lastRm = $stLastRm->fetchColumn();
            $nextSeq = $lastRm ? ((int)substr((string)$lastRm, -3) + 1) : 1;
            $noRm = $prefix . str_pad((string)$nextSeq, 3, '0', STR_PAD_LEFT);

            $pdo->prepare(
                'INSERT INTO pasien (pengguna_id, no_rm, nik, nama, tanggal_lahir, telepon, alamat)
                 VALUES (NULL, ?, ?, ?, ?, ?, ?)'
            )->execute([$noRm, $nik, $nama, $tanggalLahir, $telepon, $alamat !== '' ? $alamat : null]);
            $newPasienId = (int)$pdo->lastInsertId();

            $today = date('Y-m-d');
            $stMax = $pdo->prepare('SELECT COALESCE(MAX(nomor_antrean), 0) + 1 FROM kunjungan WHERE tanggal = ? FOR UPDATE');
            $stMax->execute([$today]);
            $nextNo = (int)$stMax->fetchColumn();

            $pdo->prepare(
                "INSERT INTO kunjungan (pasien_id, dokter_id, tanggal, jam, nomor_antrean, status)
                 VALUES (?, ?, ?, ?, ?, 'menunggu')"
            )->execute([$newPasienId, $dokterId, $today, date('H:i:00'), $nextNo]);

            $pdo->commit();
            set_flash('success', "Pasien baru ({$noRm}) berhasil didaftarkan & masuk antrean #{$nextNo}.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal mendaftarkan pasien walk-in baru (pastikan NIK belum terdaftar).');
        }
        redirect('resepsionis/antrean.php');
    }
}

$tanggalTampil = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalTampil)) {
    $tanggalTampil = date('Y-m-d');
}

$stAntrean = $pdo->prepare(
    'SELECT k.*, p.no_rm, p.nama AS pasien_nama, p.telepon, d.nama AS dokter_nama
     FROM kunjungan k
     JOIN pasien p ON p.pasien_id = k.pasien_id
     JOIN dokter d ON d.dokter_id = k.dokter_id
     WHERE k.tanggal = ?
     ORDER BY (k.nomor_antrean IS NULL) ASC, k.nomor_antrean ASC, k.jam ASC'
);
$stAntrean->execute([$tanggalTampil]);
$antreanList = $stAntrean->fetchAll();

$pasienList = $pdo->query('SELECT pasien_id, no_rm, nama FROM pasien ORDER BY nama ASC')->fetchAll();
$dokterList = $pdo->query('SELECT dokter_id, nama FROM dokter ORDER BY nama ASC')->fetchAll();

$pageTitle = 'Antrean Pasien - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <h3 class="fw-bold text-teal mb-0"><i class="bi bi-people-fill me-2"></i>Antrean & Check-in Pasien</h3>
  <form method="GET" action="<?= e(url('resepsionis/antrean.php')) ?>" class="d-flex gap-2">
    <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= e($tanggalTampil) ?>">
    <button type="submit" class="btn btn-sm btn-outline-primary">Tampilkan</button>
  </form>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold">
        Daftar Kunjungan Tanggal <?= e(date('d/m/Y', strtotime($tanggalTampil))) ?>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="text-center">No. Antrean</th>
                <th>Jam</th>
                <th>Pasien</th>
                <th>Dokter</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($antreanList)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada kunjungan pada tanggal ini.</td></tr>
              <?php else: ?>
                <?php foreach ($antreanList as $row): ?>
                  <tr>
                    <td class="text-center fw-bold fs-5">
                      <?= $row['nomor_antrean'] ? '#' . (int)$row['nomor_antrean'] : '<span class="text-muted fs-6">-</span>' ?>
                    </td>
                    <td><?= e(substr($row['jam'], 0, 5)) ?></td>
                    <td>
                      <div class="fw-semibold"><?= e($row['pasien_nama']) ?></div>
                      <div class="small text-muted"><?= e($row['no_rm']) ?> &bull; <?= e($row['telepon']) ?></div>
                    </td>
                    <td><?= e($row['dokter_nama']) ?></td>
                    <td><?= status_badge($row['status']) ?></td>
                    <td class="text-end">
                      <?php if ($row['status'] === 'terjadwal'): ?>
                        <form method="POST" action="<?= e(url('resepsionis/antrean.php')) ?>" class="d-inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="checkin">
                          <input type="hidden" name="kunjungan_id" value="<?= (int)$row['kunjungan_id'] ?>">
                          <button type="submit" class="btn btn-sm btn-success">Check-in</button>
                        </form>
                        <form method="POST" action="<?= e(url('resepsionis/antrean.php')) ?>" class="d-inline" onsubmit="return confirm('Tandai pasien tidak hadir?')">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="tidak_hadir">
                          <input type="hidden" name="kunjungan_id" value="<?= (int)$row['kunjungan_id'] ?>">
                          <button type="submit" class="btn btn-sm btn-outline-danger">No-Show</button>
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
      <div class="card-header bg-white fw-semibold">Pendaftaran Walk-in Hari Ini</div>
      <div class="card-body">
        <ul class="nav nav-tabs nav-fill mb-3" role="tablist">
          <li class="nav-item">
            <button class="nav-link active small" data-bs-toggle="tab" data-bs-target="#tabExisting" type="button">Pasien Lama</button>
          </li>
          <li class="nav-item">
            <button class="nav-link small" data-bs-toggle="tab" data-bs-target="#tabNew" type="button">Pasien Baru</button>
          </li>
        </ul>
        <div class="tab-content">
          <div class="tab-pane fade show active" id="tabExisting">
            <form method="POST" action="<?= e(url('resepsionis/antrean.php')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="walkin_existing">
              <div class="mb-3">
                <label class="form-label small">Pilih Pasien</label>
                <select name="pasien_id" class="form-select form-select-sm" required>
                  <option value="">-- Pilih Pasien --</option>
                  <?php foreach ($pasienList as $p): ?>
                    <option value="<?= (int)$p['pasien_id'] ?>"><?= e($p['no_rm'] . ' - ' . $p['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label small">Dokter Tujuan</label>
                <select name="dokter_id" class="form-select form-select-sm" required>
                  <option value="">-- Pilih Dokter --</option>
                  <?php foreach ($dokterList as $d): ?>
                    <option value="<?= (int)$d['dokter_id'] ?>"><?= e($d['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <button type="submit" class="btn btn-primary btn-sm w-100">Check-in Walk-in</button>
            </form>
          </div>
          <div class="tab-pane fade" id="tabNew">
            <form method="POST" action="<?= e(url('resepsionis/antrean.php')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="walkin_new">
              <div class="mb-2">
                <label class="form-label small">Nama Lengkap</label>
                <input type="text" name="nama" class="form-control form-control-sm" required>
              </div>
              <div class="mb-2">
                <label class="form-label small">NIK (16 digit)</label>
                <input type="text" name="nik" maxlength="16" pattern="\d{16}" class="form-control form-control-sm" required>
              </div>
              <div class="row g-2 mb-2">
                <div class="col-6">
                  <label class="form-label small">Tgl Lahir</label>
                  <input type="date" name="tanggal_lahir" class="form-control form-control-sm" required>
                </div>
                <div class="col-6">
                  <label class="form-label small">Telepon</label>
                  <input type="text" name="telepon" class="form-control form-control-sm" required>
                </div>
              </div>
              <div class="mb-2">
                <label class="form-label small">Alamat</label>
                <input type="text" name="alamat" class="form-control form-control-sm">
              </div>
              <div class="mb-3">
                <label class="form-label small">Dokter Tujuan</label>
                <select name="dokter_id" class="form-select form-select-sm" required>
                  <option value="">-- Pilih Dokter --</option>
                  <?php foreach ($dokterList as $d): ?>
                    <option value="<?= (int)$d['dokter_id'] ?>"><?= e($d['nama']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <button type="submit" class="btn btn-primary btn-sm w-100">Daftar & Check-in</button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
