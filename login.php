<?php
declare(strict_types=1);

require_once __DIR__ . '/middleware/auth.php';

if (is_logged_in()) {
    redirect(dashboard_path_for_role((string)$_SESSION['peran']));
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare('SELECT pengguna_id, username, password_hash, peran FROM pengguna WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['pengguna_id'] = (int)$user['pengguna_id'];
            $_SESSION['username']    = $user['username'];
            $_SESSION['peran']       = $user['peran'];
            $_SESSION['nama_tampil'] = $user['username'];
            unset($_SESSION['pasien_id'], $_SESSION['dokter_id']);

            if ($user['peran'] === 'pasien') {
                $stPasien = $pdo->prepare('SELECT pasien_id, nama FROM pasien WHERE pengguna_id = ? LIMIT 1');
                $stPasien->execute([(int)$user['pengguna_id']]);
                $pasien = $stPasien->fetch();
                if ($pasien) {
                    $_SESSION['pasien_id']   = (int)$pasien['pasien_id'];
                    $_SESSION['nama_tampil'] = $pasien['nama'];
                }
            } elseif ($user['peran'] === 'dokter') {
                $stDokter = $pdo->prepare('SELECT dokter_id, nama FROM dokter WHERE pengguna_id = ? LIMIT 1');
                $stDokter->execute([(int)$user['pengguna_id']]);
                $dokter = $stDokter->fetch();
                if ($dokter) {
                    $_SESSION['dokter_id']   = (int)$dokter['dokter_id'];
                    $_SESSION['nama_tampil'] = $dokter['nama'];
                }
            }

            redirect(dashboard_path_for_role($user['peran']));
        } else {
            $error = 'Username atau password salah.';
        }
    }
}

$pageTitle = 'Masuk - DentaCare';
require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-5">
    <div class="card shadow-sm">
      <div class="card-body p-4">
        <h4 class="fw-bold mb-1 text-teal"><i class="bi bi-shield-lock me-2"></i>Masuk DentaCare</h4>
        <p class="text-muted small mb-4">Silakan masukkan kredensial akun Anda.</p>

        <?php if ($error !== ''): ?>
          <div class="alert alert-danger"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="<?= e(url('login.php')) ?>">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label for="username" class="form-label">Username</label>
            <input type="text" class="form-control" id="username" name="username" value="<?= e($username) ?>" required autofocus>
          </div>
          <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input type="password" class="form-control" id="password" name="password" required>
          </div>
          <button type="submit" class="btn btn-primary w-100">Masuk</button>
        </form>

        <div class="text-center mt-3 small">
          Belum punya akun pasien? <a href="<?= e(url('register.php')) ?>">Daftar di sini</a>
        </div>
      </div>
    </div>

    <div class="card mt-3 bg-white">
      <div class="card-body py-3 px-4 small">
        <div class="fw-semibold mb-1 text-muted">Akun Demo (password: <code>password123</code>)</div>
        <div class="d-flex flex-wrap gap-1">
          <?php foreach (['pasien1', 'resepsionis1', 'dokter1', 'kasir1', 'manajer1', 'penjamin1'] as $demoUser): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 demo-fill" data-user="<?= e($demoUser) ?>">
              <?= e($demoUser) ?>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
document.querySelectorAll('.demo-fill').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.getElementById('username').value = btn.dataset.user;
    document.getElementById('password').value = 'password123';
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
