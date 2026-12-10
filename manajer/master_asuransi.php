<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['manajer']);

$editData = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM asuransi WHERE asuransi_id = ? LIMIT 1');
    $st->execute([(int)$_GET['edit']]);
    $editData = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id   = (int)($_POST['asuransi_id'] ?? 0);
        $nama = trim((string)($_POST['nama_asuransi'] ?? ''));

        if ($nama === '') {
            set_flash('danger', 'Nama asuransi wajib diisi.');
            redirect('manajer/master_asuransi.php');
        }

        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE asuransi SET nama_asuransi = ? WHERE asuransi_id = ?')->execute([$nama, $id]);
                set_flash('success', 'Data asuransi berhasil diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO asuransi (nama_asuransi) VALUES (?)')->execute([$nama]);
                set_flash('success', 'Asuransi baru berhasil ditambahkan.');
            }
        } catch (Throwable $e) {
            set_flash('danger', 'Gagal menyimpan data asuransi (nama harus unik).');
        }
        redirect('manajer/master_asuransi.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['asuransi_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM asuransi WHERE asuransi_id = ?')->execute([$id]);
            set_flash('success', 'Data asuransi berhasil dihapus.');
        } catch (Throwable $e) {
            set_flash('danger', 'Asuransi tidak dapat dihapus karena sudah terikat dengan polis pasien.');
        }
        redirect('manajer/master_asuransi.php');
    }
}

$items = $pdo->query('SELECT * FROM asuransi ORDER BY nama_asuransi ASC')->fetchAll();

$pageTitle = 'Master Asuransi - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white fw-semibold"><?= $editData ? 'Edit Asuransi' : 'Tambah Asuransi' ?></div>
      <div class="card-body">
        <form method="POST" action="<?= e(url('manajer/master_asuransi.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="asuransi_id" value="<?= e($editData['asuransi_id'] ?? 0) ?>">

          <div class="mb-3">
            <label class="form-label">Nama Perusahaan / Program Asuransi</label>
            <input type="text" name="nama_asuransi" class="form-control" value="<?= e($editData['nama_asuransi'] ?? '') ?>" required>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1"><?= $editData ? 'Simpan' : 'Tambah' ?></button>
            <?php if ($editData): ?>
              <a href="<?= e(url('manajer/master_asuransi.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Daftar Master Asuransi</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Nama Asuransi</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $item): ?>
                <tr>
                  <td class="fw-semibold"><?= e($item['nama_asuransi']) ?></td>
                  <td class="text-end">
                    <a href="<?= e(url('manajer/master_asuransi.php?edit=' . (int)$item['asuransi_id'])) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                    <form method="POST" action="<?= e(url('manajer/master_asuransi.php')) ?>" class="d-inline" onsubmit="return confirm('Hapus asuransi ini?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="asuransi_id" value="<?= (int)$item['asuransi_id'] ?>">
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
