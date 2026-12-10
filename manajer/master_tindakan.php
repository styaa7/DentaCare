<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['manajer']);

$editData = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM tindakan WHERE tindakan_id = ? LIMIT 1');
    $st->execute([(int)$_GET['edit']]);
    $editData = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id    = (int)($_POST['tindakan_id'] ?? 0);
        $nama  = trim((string)($_POST['nama_tindakan'] ?? ''));
        $tarif = (float)($_POST['tarif'] ?? -1);

        if ($nama === '' || $tarif < 0) {
            set_flash('danger', 'Nama tindakan wajib diisi dan tarif tidak boleh negatif.');
            redirect('manajer/master_tindakan.php');
        }

        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE tindakan SET nama_tindakan = ?, tarif = ? WHERE tindakan_id = ?')->execute([$nama, $tarif, $id]);
                set_flash('success', 'Data tindakan berhasil diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO tindakan (nama_tindakan, tarif) VALUES (?, ?)')->execute([$nama, $tarif]);
                set_flash('success', 'Tindakan baru berhasil ditambahkan.');
            }
        } catch (Throwable $e) {
            set_flash('danger', 'Gagal menyimpan tindakan (nama tindakan harus unik).');
        }
        redirect('manajer/master_tindakan.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['tindakan_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM tindakan WHERE tindakan_id = ?')->execute([$id]);
            set_flash('success', 'Tindakan berhasil dihapus.');
        } catch (Throwable $e) {
            set_flash('danger', 'Tindakan tidak dapat dihapus karena sudah dipakai pada riwayat medis.');
        }
        redirect('manajer/master_tindakan.php');
    }
}

$items = $pdo->query('SELECT * FROM tindakan ORDER BY nama_tindakan ASC')->fetchAll();

$pageTitle = 'Master Tindakan - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white fw-semibold"><?= $editData ? 'Edit Tindakan' : 'Tambah Tindakan' ?></div>
      <div class="card-body">
        <form method="POST" action="<?= e(url('manajer/master_tindakan.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="tindakan_id" value="<?= e($editData['tindakan_id'] ?? 0) ?>">

          <div class="mb-3">
            <label class="form-label">Nama Tindakan</label>
            <input type="text" name="nama_tindakan" class="form-control" value="<?= e($editData['nama_tindakan'] ?? '') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Tarif (Rp)</label>
            <input type="number" name="tarif" min="0" step="500" class="form-control" value="<?= e($editData['tarif'] ?? '0') ?>" required>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1"><?= $editData ? 'Simpan' : 'Tambah' ?></button>
            <?php if ($editData): ?>
              <a href="<?= e(url('manajer/master_tindakan.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Daftar Master Tindakan</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Nama Tindakan</th>
                <th class="text-end">Tarif</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $item): ?>
                <tr>
                  <td class="fw-semibold"><?= e($item['nama_tindakan']) ?></td>
                  <td class="text-end"><?= e(format_rupiah($item['tarif'])) ?></td>
                  <td class="text-end">
                    <a href="<?= e(url('manajer/master_tindakan.php?edit=' . (int)$item['tindakan_id'])) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                    <form method="POST" action="<?= e(url('manajer/master_tindakan.php')) ?>" class="d-inline" onsubmit="return confirm('Hapus tindakan ini?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="tindakan_id" value="<?= (int)$item['tindakan_id'] ?>">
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
