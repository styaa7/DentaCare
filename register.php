<?php
declare(strict_types=1);

require_once __DIR__ . '/middleware/auth.php';

if (is_logged_in()) {
    redirect(dashboard_path_for_role((string)$_SESSION['peran']));
}

$errors = [];
$form = [
    'username'      => '',
    'nama'          => '',
    'nik'           => '',
    'tanggal_lahir' => '',
    'telepon'       => '',
    'alamat'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($form as $key => $_) {
        $form[$key] = trim((string)($_POST[$key] ?? ''));
    }
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['konfirmasi_password'] ?? '');

    if ($form['username'] === '' || strlen($form['username']) < 3) {
        $errors[] = 'Username minimal 3 karakter.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password minimal 6 karakter.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Konfirmasi password tidak cocok.';
    }
    if ($form['nama'] === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    }
    if (!preg_match('/^\d{16}$/', $form['nik'])) {
        $errors[] = 'NIK harus terdiri dari tepat 16 digit angka.';
    }
    if ($form['tanggal_lahir'] === '') {
        $errors[] = 'Tanggal lahir wajib diisi.';
    }
    if ($form['telepon'] === '') {
        $errors[] = 'Nomor telepon wajib diisi.';
    }

    if (empty($errors)) {
        $stCheckUser = $pdo->prepare('SELECT pengguna_id FROM pengguna WHERE username = ? LIMIT 1');
        $stCheckUser->execute([$form['username']]);
        if ($stCheckUser->fetch()) {
            $errors[] = 'Username sudah digunakan.';
        }

        $stCheckNik = $pdo->prepare('SELECT pasien_id FROM pasien WHERE nik = ? LIMIT 1');
        $stCheckNik->execute([$form['nik']]);
        if ($stCheckNik->fetch()) {
            $errors[] = 'NIK sudah terdaftar dalam sistem.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stUser = $pdo->prepare("INSERT INTO pengguna (username, password_hash, peran) VALUES (?, ?, 'pasien')");
            $stUser->execute([$form['username'], $hash]);
            $penggunaId = (int)$pdo->lastInsertId();

            $prefix = 'RM-' . date('Ymd') . '-';
            $stLastRm = $pdo->prepare('SELECT no_rm FROM pasien WHERE no_rm LIKE ? ORDER BY no_rm DESC LIMIT 1 FOR UPDATE');
            $stLastRm->execute([$prefix . '%']);
            $lastRm = $stLastRm->fetchColumn();
            $nextSeq = $lastRm ? ((int)substr((string)$lastRm, -3) + 1) : 1;
            $noRm = $prefix . str_pad((string)$nextSeq, 3, '0', STR_PAD_LEFT);

            $stPasien = $pdo->prepare(
                'INSERT INTO pasien (pengguna_id, no_rm, nik, nama, tanggal_lahir, telepon, alamat)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stPasien->execute([
                $penggunaId,
                $noRm,
                $form['nik'],
                $form['nama'],
                $form['tanggal_lahir'],
                $form['telepon'],
                $form['alamat'] !== '' ? $form['alamat'] : null,
            ]);

            $pdo->commit();
            set_flash('success', 'Registrasi berhasil! Nomor Rekam Medis Anda: ' . $noRm . '. Silakan login.');
            redirect('login.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Gagal melakukan registrasi. Silakan periksa kembali data Anda.';
        }
    }
}

$pageTitle = 'Registrasi Pasien - DentaCare';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h4 class="fw-bold text-teal mb-1"><i class="bi bi-person-plus-fill me-2"></i>Registrasi Pasien Baru</h4>
        <p class="text-muted small mb-4">Nomor Rekam Medis (No. RM) akan dibuat otomatis setelah pendaftaran.</p>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-danger">
            <ul class="mb-0 ps-3">
              <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(url('register.php')) ?>">
          <?= csrf_field() ?>
          <div class="row g-3">
            <div class="col-md-6">
              <label for="nama" class="form-label">Nama Lengkap</label>
              <input type="text" class="form-control" id="nama" name="nama" value="<?= e($form['nama']) ?>" required>
            </div>
            <div class="col-md-6">
              <label for="nik" class="form-label">NIK (16 Digit)</label>
              <input type="text" class="form-control" id="nik" name="nik" maxlength="16" pattern="\d{16}" value="<?= e($form['nik']) ?>" required>
            </div>
            <div class="col-md-6">
              <label for="tanggal_lahir" class="form-label">Tanggal Lahir</label>
              <input type="date" class="form-control" id="tanggal_lahir" name="tanggal_lahir" value="<?= e($form['tanggal_lahir']) ?>" required>
            </div>
            <div class="col-md-6">
              <label for="telepon" class="form-label">No. Telepon / WhatsApp</label>
              <input type="text" class="form-control" id="telepon" name="telepon" value="<?= e($form['telepon']) ?>" required>
            </div>
            <div class="col-12">
              <label for="alamat" class="form-label">Alamat</label>
              <textarea class="form-control" id="alamat" name="alamat" rows="2"><?= e($form['alamat']) ?></textarea>
            </div>
            <hr class="my-2">
            <div class="col-md-4">
              <label for="username" class="form-label">Username</label>
              <input type="text" class="form-control" id="username" name="username" value="<?= e($form['username']) ?>" required>
            </div>
            <div class="col-md-4">
              <label for="password" class="form-label">Password</label>
              <input type="password" class="form-control" id="password" name="password" minlength="6" required>
            </div>
            <div class="col-md-4">
              <label for="konfirmasi_password" class="form-label">Konfirmasi Password</label>
              <input type="password" class="form-control" id="konfirmasi_password" name="konfirmasi_password" minlength="6" required>
            </div>
          </div>

          <div class="mt-4 d-flex justify-content-between align-items-center">
            <a href="<?= e(url('login.php')) ?>" class="text-decoration-none small">Sudah punya akun? Masuk</a>
            <button type="submit" class="btn btn-primary px-4">Daftar Sekarang</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
