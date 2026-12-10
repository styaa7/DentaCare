<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['manajer']);

$allowedRoles = ['pasien', 'resepsionis', 'dokter', 'kasir', 'manajer', 'penjamin'];
$editData = null;

if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $st = $pdo->prepare(
        'SELECT u.pengguna_id, u.username, u.peran, d.no_str, d.nama AS dokter_nama, d.spesialisasi
         FROM pengguna u
         LEFT JOIN dokter d ON d.pengguna_id = u.pengguna_id
         WHERE u.pengguna_id = ? LIMIT 1'
    );
    $st->execute([$editId]);
    $editData = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id       = (int)($_POST['pengguna_id'] ?? 0);
        $username = trim((string)($_POST['username'] ?? ''));
        $peran    = trim((string)($_POST['peran'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $noStr    = trim((string)($_POST['no_str'] ?? ''));
        $namaDok  = trim((string)($_POST['dokter_nama'] ?? ''));
        $spes     = trim((string)($_POST['spesialisasi'] ?? ''));

        if ($username === '' || !in_array($peran, $allowedRoles, true)) {
            set_flash('danger', 'Username dan peran wajib valid.');
            redirect('manajer/pengguna.php');
        }
        if ($id === 0 && strlen($password) < 6) {
            set_flash('danger', 'Password untuk pengguna baru minimal 6 karakter.');
            redirect('manajer/pengguna.php');
        }
        if ($peran === 'dokter' && ($noStr === '' || $namaDok === '')) {
            set_flash('danger', 'Untuk peran dokter, No. STR dan Nama Dokter wajib diisi.');
            redirect('manajer/pengguna.php');
        }

        try {
            $pdo->beginTransaction();

            if ($id > 0) {
                if ($password !== '') {
                    if (strlen($password) < 6) {
                        throw new RuntimeException('Password baru minimal 6 karakter.');
                    }
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $st = $pdo->prepare('UPDATE pengguna SET username = ?, peran = ?, password_hash = ? WHERE pengguna_id = ?');
                    $st->execute([$username, $peran, $hash, $id]);
                } else {
                    $st = $pdo->prepare('UPDATE pengguna SET username = ?, peran = ? WHERE pengguna_id = ?');
                    $st->execute([$username, $peran, $id]);
                }

                if ($peran === 'dokter') {
                    $stCek = $pdo->prepare('SELECT dokter_id FROM dokter WHERE pengguna_id = ? LIMIT 1');
                    $stCek->execute([$id]);
                    if ($stCek->fetch()) {
                        $stDok = $pdo->prepare('UPDATE dokter SET no_str = ?, nama = ?, spesialisasi = ? WHERE pengguna_id = ?');
                        $stDok->execute([$noStr, $namaDok, $spes !== '' ? $spes : null, $id]);
                    } else {
                        $stDok = $pdo->prepare('INSERT INTO dokter (pengguna_id, no_str, nama, spesialisasi) VALUES (?, ?, ?, ?)');
                        $stDok->execute([$id, $noStr, $namaDok, $spes !== '' ? $spes : null]);
                    }
                }
                set_flash('success', 'Data pengguna berhasil diperbarui.');
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $st = $pdo->prepare('INSERT INTO pengguna (username, password_hash, peran) VALUES (?, ?, ?)');
                $st->execute([$username, $hash, $peran]);
                $newId = (int)$pdo->lastInsertId();

                if ($peran === 'dokter') {
                    $stDok = $pdo->prepare('INSERT INTO dokter (pengguna_id, no_str, nama, spesialisasi) VALUES (?, ?, ?, ?)');
                    $stDok->execute([$newId, $noStr, $namaDok, $spes !== '' ? $spes : null]);
                }
                set_flash('success', 'Pengguna baru berhasil ditambahkan.');
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal menyimpan pengguna: ' . $e->getMessage());
        }
        redirect('manajer/pengguna.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['pengguna_id'] ?? 0);
        if ($id === (int)$_SESSION['pengguna_id']) {
            set_flash('danger', 'Anda tidak dapat menghapus akun yang sedang digunakan.');
            redirect('manajer/pengguna.php');
        }
        try {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM dokter WHERE pengguna_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM pengguna WHERE pengguna_id = ?')->execute([$id]);
            $pdo->commit();
            set_flash('success', 'Pengguna berhasil dihapus.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Pengguna tidak dapat dihapus karena masih memiliki data terkait (jadwal/kunjungan/pasien).');
        }
        redirect('manajer/pengguna.php');
    }
}

$users = $pdo->query(
    'SELECT u.pengguna_id, u.username, u.peran, d.dokter_id, d.no_str, d.nama AS dokter_nama, d.spesialisasi, p.no_rm, p.nama AS pasien_nama
     FROM pengguna u
     LEFT JOIN dokter d ON d.pengguna_id = u.pengguna_id
     LEFT JOIN pasien p ON p.pengguna_id = u.pengguna_id
     ORDER BY u.pengguna_id DESC'
)->fetchAll();

$pageTitle = 'Kelola Pengguna & Staf - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white fw-semibold">
        <?= $editData ? 'Edit Pengguna' : 'Tambah Pengguna / Staf' ?>
      </div>
      <div class="card-body">
        <form method="POST" action="<?= e(url('manajer/pengguna.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="pengguna_id" value="<?= e($editData['pengguna_id'] ?? 0) ?>">

          <div class="mb-3">
            <label class="form-label">Username</label>
            <input type="text" name="username" class="form-control" value="<?= e($editData['username'] ?? '') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Peran</label>
            <select name="peran" id="peranSelect" class="form-select" required>
              <?php foreach ($allowedRoles as $r): ?>
                <option value="<?= e($r) ?>" <?= (($editData['peran'] ?? '') === $r) ? 'selected' : '' ?>>
                  <?= e(ucfirst($r)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Password <?= $editData ? '<small class="text-muted">(kosongkan jika tidak ubah)</small>' : '' ?></label>
            <input type="password" name="password" class="form-control" <?= $editData ? '' : 'required minlength="6"' ?>>
          </div>

          <div id="dokterFields" class="border rounded p-3 mb-3 bg-light" style="display: none;">
            <div class="fw-semibold small text-teal mb-2">Detail Profil Dokter</div>
            <div class="mb-2">
              <label class="form-label small">No. STR</label>
              <input type="text" name="no_str" class="form-control form-control-sm" value="<?= e($editData['no_str'] ?? '') ?>">
            </div>
            <div class="mb-2">
              <label class="form-label small">Nama Dokter</label>
              <input type="text" name="dokter_nama" class="form-control form-control-sm" value="<?= e($editData['dokter_nama'] ?? '') ?>">
            </div>
            <div>
              <label class="form-label small">Spesialisasi</label>
              <input type="text" name="spesialisasi" class="form-control form-control-sm" value="<?= e($editData['spesialisasi'] ?? '') ?>">
            </div>
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1"><?= $editData ? 'Simpan Perubahan' : 'Tambah Pengguna' ?></button>
            <?php if ($editData): ?>
              <a href="<?= e(url('manajer/pengguna.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold">Daftar Akun Pengguna</div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Username</th>
                <th>Peran</th>
                <th>Detail Profil</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
                <tr>
                  <td class="fw-semibold"><?= e($u['username']) ?></td>
                  <td><span class="badge bg-secondary text-uppercase"><?= e($u['peran']) ?></span></td>
                  <td class="small">
                    <?php if ($u['peran'] === 'dokter' && $u['dokter_nama']): ?>
                      <?= e($u['dokter_nama']) ?> <span class="text-muted">(<?= e($u['no_str']) ?>)</span>
                    <?php elseif ($u['peran'] === 'pasien' && $u['pasien_nama']): ?>
                      <?= e($u['pasien_nama']) ?> <span class="text-muted">(<?= e($u['no_rm']) ?>)</span>
                    <?php else: ?>
                      <span class="text-muted">-</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end">
                    <a href="<?= e(url('manajer/pengguna.php?edit=' . (int)$u['pengguna_id'])) ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                    <?php if ((int)$u['pengguna_id'] !== (int)$_SESSION['pengguna_id']): ?>
                      <form method="POST" action="<?= e(url('manajer/pengguna.php')) ?>" class="d-inline" onsubmit="return confirm('Hapus pengguna ini?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="pengguna_id" value="<?= (int)$u['pengguna_id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                      </form>
                    <?php endif; ?>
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

<script>
const peranSelect = document.getElementById('peranSelect');
const dokterFields = document.getElementById('dokterFields');
function toggleDokterFields() {
  dokterFields.style.display = peranSelect.value === 'dokter' ? 'block' : 'none';
}
peranSelect.addEventListener('change', toggleDokterFields);
toggleDokterFields();
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
