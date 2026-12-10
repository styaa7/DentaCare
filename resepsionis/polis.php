<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['resepsionis']);

$editData = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM polis WHERE polis_id = ? LIMIT 1');
    $st->execute([(int)$_GET['edit']]);
    $editData = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id         = (int)($_POST['polis_id'] ?? 0);
        $pasienId   = (int)($_POST['pasien_id'] ?? 0);
        $asuransiId = (int)($_POST['asuransi_id'] ?? 0);
        $nomorPolis = trim((string)($_POST['nomor_polis'] ?? ''));

        if ($pasienId <= 0 || $asuransiId <= 0 || $nomorPolis === '') {
            set_flash('danger', 'Pasien, asuransi, dan nomor polis wajib diisi.');
            redirect('resepsionis/polis.php');
        }

        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE polis SET pasien_id = ?, asuransi_id = ?, nomor_polis = ? WHERE polis_id = ?')
                    ->execute([$pasienId, $asuransiId, $nomorPolis, $id]);
                set_flash('success', 'Data polis asuransi berhasil diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO polis (pasien_id, asuransi_id, nomor_polis) VALUES (?, ?, ?)')
                    ->execute([$pasienId, $asuransiId, $nomorPolis]);
                set_flash('success', 'Polis asuransi pasien berhasil ditambahkan.');
            }
        } catch (Throwable $e) {
            set_flash('danger', 'Gagal menyimpan polis (pastikan nomor polis unik).');
        }
        redirect('resepsionis/polis.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['polis_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM polis WHERE polis_id = ?')->execute([$id]);
            set_flash('success', 'Data polis dihapus.');
        } catch (Throwable $e) {
            set_flash('danger', 'Polis tidak dapat dihapus karena sudah digunakan pada klaim asuransi.');
        }
        redirect('resepsionis/polis.php');
    }
}

$pasienList   = $pdo->query('SELECT pasien_id, no_rm, nama FROM pasien ORDER BY nama ASC')->fetchAll();
$asuransiList = $pdo->query('SELECT asuransi_id, nama_asuransi FROM asuransi ORDER BY nama_asuransi ASC')->fetchAll();
$polisList    = $pdo->query(
    'SELECT pl.*, p.no_rm, p.nama AS pasien_nama, a.nama_asuransi
     FROM polis pl
     JOIN pasien p ON p.pasien_id = pl.pasien_id
     JOIN asuransi a ON a.asuransi_id = pl.asuransi_id
     ORDER BY pl.polis_id DESC'
)->fetchAll();

$pageTitle = 'Data Polis Asuransi - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white fw-semibold"><?= $editData ? 'Edit Polis Pasien' : 'Tambah Polis Pasien' ?></div>
      <div class="card-body">
        <form method="POST" action="<?= e(url('resepsionis/polis.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="polis_id" value="<?= e($editData['polis_id'] ?? 0) ?>">

          <div class="mb-3">
            <label class="form-label">Pasien</label>
            <select name="pasien_id" class="form-select" required>
              <option value="">-- Pilih Pasien --</option>
              <?php foreach ($pasienList as $p): ?>
                <option value="<?= (int)$p['pasien_id'] ?>" <?= ((int)($editData['pasien_id'] ?? 0) === (int)$p['pasien_id']) ? 'selected' : '' ?>>
                  <?= e($p['no_rm'] . ' - ' . $p['nama']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Asuransi</label>
            <select name="asuransi_id" class="form-select" required>
              <option value="">-- Pilih Asuransi --</option>
              <?php foreach ($asuransiList as $a): ?>
                <option value="<?= (int)$a['asuransi_id'] ?>" <?= ((int)($editData['asuransi_id'] ?? 0) === (int)$a['asuransi_id']) ? 'selected' : '' ?>>
                  <?= e($a['nama_asuransi']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Nomor Polis</label>
            <input type="text" name="nomor_polis" class="form-control" value="<?= e($editData['nomor_polis'] ?? '') ?>" required>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1"><?= $editData ? 'Simpan' : 'Tambah Polis' ?></button>
            <?php if ($editData): ?>
              <a href="<?= e(url('resepsionis/polis.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Daftar Kepemilikan Polis Pasien</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Pasien</th>
                <th>Asuransi</th>
                <th>Nomor Polis</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($polisList)): ?>
                <tr><td colspan="4" class="text-center text-muted py-4">Belum ada data polis asuransi.</td></tr>
              <?php else: ?>
                <?php foreach ($polisList as $pl): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e($pl['pasien_nama']) ?></div>
                      <div class="small text-muted"><?= e($pl['no_rm']) ?></div>
                    </td>
                    <td><?= e($pl['nama_asuransi']) ?></td>
                    <td><code><?= e($pl['nomor_polis']) ?></code></td>
                    <td class="text-end">
                      <a href="<?= e(url('resepsionis/polis.php?edit=' . (int)$pl['polis_id'])) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                      <form method="POST" action="<?= e(url('resepsionis/polis.php')) ?>" class="d-inline" onsubmit="return confirm('Hapus polis ini?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="polis_id" value="<?= (int)$pl['polis_id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                      </form>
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
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
