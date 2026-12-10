<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['manajer']);

$days = ['senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
$editData = null;

if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM jadwal_praktik WHERE jadwal_id = ? LIMIT 1');
    $st->execute([(int)$_GET['edit']]);
    $editData = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id         = (int)($_POST['jadwal_id'] ?? 0);
        $dokterId   = (int)($_POST['dokter_id'] ?? 0);
        $hari       = trim((string)($_POST['hari'] ?? ''));
        $jamMulai   = trim((string)($_POST['jam_mulai'] ?? ''));
        $jamSelesai = trim((string)($_POST['jam_selesai'] ?? ''));

        if ($dokterId <= 0 || !in_array($hari, $days, true) || $jamMulai === '' || $jamSelesai === '') {
            set_flash('danger', 'Semua field jadwal wajib diisi dengan benar.');
            redirect('manajer/master_jadwal.php');
        }
        if ($jamSelesai <= $jamMulai) {
            set_flash('danger', 'Jam selesai harus lebih besar dari jam mulai.');
            redirect('manajer/master_jadwal.php');
        }

        try {
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE jadwal_praktik SET dokter_id = ?, hari = ?, jam_mulai = ?, jam_selesai = ? WHERE jadwal_id = ?');
                $st->execute([$dokterId, $hari, $jamMulai, $jamSelesai, $id]);
                set_flash('success', 'Jadwal praktik berhasil diperbarui.');
            } else {
                $st = $pdo->prepare('INSERT INTO jadwal_praktik (dokter_id, hari, jam_mulai, jam_selesai) VALUES (?, ?, ?, ?)');
                $st->execute([$dokterId, $hari, $jamMulai, $jamSelesai]);
                set_flash('success', 'Jadwal praktik baru berhasil ditambahkan.');
            }
        } catch (Throwable $e) {
            set_flash('danger', 'Gagal menyimpan jadwal (kemungkinan duplikat dokter, hari, dan jam mulai).');
        }
        redirect('manajer/master_jadwal.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['jadwal_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM jadwal_praktik WHERE jadwal_id = ?')->execute([$id]);
            set_flash('success', 'Jadwal praktik dihapus.');
        } catch (Throwable $e) {
            set_flash('danger', 'Gagal menghapus jadwal praktik.');
        }
        redirect('manajer/master_jadwal.php');
    }
}

$dokterList = $pdo->query('SELECT dokter_id, nama, spesialisasi FROM dokter ORDER BY nama ASC')->fetchAll();
$jadwalList = $pdo->query(
    "SELECT j.*, d.nama AS dokter_nama, d.spesialisasi
     FROM jadwal_praktik j
     JOIN dokter d ON d.dokter_id = j.dokter_id
     ORDER BY d.nama ASC, FIELD(j.hari,'senin','selasa','rabu','kamis','jumat','sabtu','minggu'), j.jam_mulai ASC"
)->fetchAll();

$pageTitle = 'Master Jadwal Praktik - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white fw-semibold">
        <?= $editData ? 'Edit Jadwal Praktik' : 'Tambah Jadwal Praktik' ?>
      </div>
      <div class="card-body">
        <form method="POST" action="<?= e(url('manajer/master_jadwal.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="jadwal_id" value="<?= e($editData['jadwal_id'] ?? 0) ?>">

          <div class="mb-3">
            <label class="form-label">Dokter</label>
            <select name="dokter_id" class="form-select" required>
              <option value="">-- Pilih Dokter --</option>
              <?php foreach ($dokterList as $d): ?>
                <option value="<?= (int)$d['dokter_id'] ?>" <?= ((int)($editData['dokter_id'] ?? 0) === (int)$d['dokter_id']) ? 'selected' : '' ?>>
                  <?= e($d['nama']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Hari</label>
            <select name="hari" class="form-select" required>
              <?php foreach ($days as $day): ?>
                <option value="<?= e($day) ?>" <?= (($editData['hari'] ?? '') === $day) ? 'selected' : '' ?>>
                  <?= e(ucfirst($day)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label">Jam Mulai</label>
              <input type="time" name="jam_mulai" class="form-control" value="<?= e(isset($editData['jam_mulai']) ? substr($editData['jam_mulai'], 0, 5) : '09:00') ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label">Jam Selesai</label>
              <input type="time" name="jam_selesai" class="form-control" value="<?= e(isset($editData['jam_selesai']) ? substr($editData['jam_selesai'], 0, 5) : '13:00') ?>" required>
            </div>
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1"><?= $editData ? 'Simpan' : 'Tambah Jadwal' ?></button>
            <?php if ($editData): ?>
              <a href="<?= e(url('manajer/master_jadwal.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Daftar Jadwal Praktik</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Dokter</th>
                <th>Hari</th>
                <th>Jam Praktik</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($jadwalList as $j): ?>
                <tr>
                  <td>
                    <div class="fw-semibold"><?= e($j['dokter_nama']) ?></div>
                    <div class="small text-muted"><?= e($j['spesialisasi'] ?: 'Umum') ?></div>
                  </td>
                  <td><?= e(ucfirst($j['hari'])) ?></td>
                  <td><?= e(substr($j['jam_mulai'], 0, 5) . ' - ' . substr($j['jam_selesai'], 0, 5)) ?></td>
                  <td class="text-end">
                    <a href="<?= e(url('manajer/master_jadwal.php?edit=' . (int)$j['jadwal_id'])) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                    <form method="POST" action="<?= e(url('manajer/master_jadwal.php')) ?>" class="d-inline" onsubmit="return confirm('Hapus jadwal ini?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="jadwal_id" value="<?= (int)$j['jadwal_id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
