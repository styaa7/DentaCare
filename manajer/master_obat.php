<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['manajer']);

$editData = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM obat WHERE obat_id = ? LIMIT 1');
    $st->execute([(int)$_GET['edit']]);
    $editData = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id     = (int)($_POST['obat_id'] ?? 0);
        $nama   = trim((string)($_POST['nama_obat'] ?? ''));
        $satuan = trim((string)($_POST['satuan'] ?? ''));
        $harga  = (float)($_POST['harga'] ?? -1);
        $stok   = (int)($_POST['stok'] ?? -1);

        if ($nama === '' || $satuan === '' || $harga < 0 || $stok < 0) {
            set_flash('danger', 'Nama obat, satuan, harga (>=0), dan stok (>=0) wajib valid.');
            redirect('manajer/master_obat.php');
        }

        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE obat SET nama_obat = ?, satuan = ?, harga = ?, stok = ? WHERE obat_id = ?')
                    ->execute([$nama, $satuan, $harga, $stok, $id]);
                set_flash('success', 'Data obat berhasil diperbarui.');
            } else {
                $pdo->prepare('INSERT INTO obat (nama_obat, satuan, harga, stok) VALUES (?, ?, ?, ?)')
                    ->execute([$nama, $satuan, $harga, $stok]);
                set_flash('success', 'Obat baru berhasil ditambahkan.');
            }
        } catch (Throwable $e) {
            set_flash('danger', 'Gagal menyimpan data obat (nama obat harus unik).');
        }
        redirect('manajer/master_obat.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['obat_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM obat WHERE obat_id = ?')->execute([$id]);
            set_flash('success', 'Obat berhasil dihapus.');
        } catch (Throwable $e) {
            set_flash('danger', 'Obat tidak dapat dihapus karena sudah tercantum pada resep pasien.');
        }
        redirect('manajer/master_obat.php');
    }
}

$items = $pdo->query('SELECT * FROM obat ORDER BY nama_obat ASC')->fetchAll();

$pageTitle = 'Master Obat - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white fw-semibold"><?= $editData ? 'Edit Obat' : 'Tambah Obat' ?></div>
      <div class="card-body">
        <form method="POST" action="<?= e(url('manajer/master_obat.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="obat_id" value="<?= e($editData['obat_id'] ?? 0) ?>">

          <div class="mb-3">
            <label class="form-label">Nama Obat</label>
            <input type="text" name="nama_obat" class="form-control" value="<?= e($editData['nama_obat'] ?? '') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Satuan</label>
            <input type="text" name="satuan" placeholder="tablet / kapsul / botol" class="form-control" value="<?= e($editData['satuan'] ?? '') ?>" required>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label">Harga (Rp)</label>
              <input type="number" name="harga" min="0" step="100" class="form-control" value="<?= e($editData['harga'] ?? '0') ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label">Stok</label>
              <input type="number" name="stok" min="0" class="form-control" value="<?= e($editData['stok'] ?? '0') ?>" required>
            </div>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1"><?= $editData ? 'Simpan' : 'Tambah' ?></button>
            <?php if ($editData): ?>
              <a href="<?= e(url('manajer/master_obat.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Daftar Master Obat</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Nama Obat</th>
                <th>Satuan</th>
                <th class="text-end">Harga</th>
                <th class="text-center">Stok</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $item): ?>
                <tr>
                  <td class="fw-semibold"><?= e($item['nama_obat']) ?></td>
                  <td><?= e($item['satuan']) ?></td>
                  <td class="text-end"><?= e(format_rupiah($item['harga'])) ?></td>
                  <td class="text-center"><?= (int)$item['stok'] ?></td>
                  <td class="text-end">
                    <a href="<?= e(url('manajer/master_obat.php?edit=' . (int)$item['obat_id'])) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                    <form method="POST" action="<?= e(url('manajer/master_obat.php')) ?>" class="d-inline" onsubmit="return confirm('Hapus obat ini?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="obat_id" value="<?= (int)$item['obat_id'] ?>">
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
