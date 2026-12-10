<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('is_logged_in')) {
    function is_logged_in(): bool
    {
        return !empty($_SESSION['pengguna_id']) && !empty($_SESSION['peran']);
    }
}

if (!function_exists('current_user')) {
    function current_user(): ?array
    {
        if (!is_logged_in()) {
            return null;
        }
        return [
            'pengguna_id'  => (int)$_SESSION['pengguna_id'],
            'username'     => (string)($_SESSION['username'] ?? ''),
            'peran'        => (string)$_SESSION['peran'],
            'pasien_id'    => isset($_SESSION['pasien_id']) ? (int)$_SESSION['pasien_id'] : null,
            'dokter_id'    => isset($_SESSION['dokter_id']) ? (int)$_SESSION['dokter_id'] : null,
            'nama_tampil'  => (string)($_SESSION['nama_tampil'] ?? $_SESSION['username'] ?? ''),
        ];
    }
}

if (!function_exists('dashboard_path_for_role')) {
    function dashboard_path_for_role(string $peran): string
    {
        $routes = [
            'pasien'      => 'pasien/dashboard.php',
            'resepsionis' => 'resepsionis/antrean.php',
            'dokter'      => 'dokter/antrean.php',
            'kasir'       => 'kasir/tagihan.php',
            'manajer'     => 'manajer/dashboard.php',
            'penjamin'    => 'penjamin/klaim.php',
        ];
        return $routes[$peran] ?? 'index.php';
    }
}

if (!function_exists('require_role')) {
    function require_role(array $allowed_roles): void
    {
        if (!is_logged_in()) {
            set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses halaman ini.');
            redirect('login.php');
        }

        $role = (string)($_SESSION['peran'] ?? '');
        if (!in_array($role, $allowed_roles, true)) {
            http_response_code(403);
            $home = url(dashboard_path_for_role($role));
            echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
            echo '<title>Akses Ditolak - DentaCare</title>';
            echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
            echo '</head><body class="bg-light d-flex align-items-center min-vh-100">';
            echo '<div class="container"><div class="row justify-content-center"><div class="col-md-6">';
            echo '<div class="card shadow-sm border-0"><div class="card-body p-4 text-center">';
            echo '<h1 class="display-5 fw-bold text-danger">403</h1>';
            echo '<h4 class="mb-2">Akses Ditolak</h4>';
            echo '<p class="text-muted mb-4">Peran akun Anda (<strong>' . e($role) . '</strong>) tidak memiliki izin untuk membuka halaman ini.</p>';
            echo '<a href="' . e($home) . '" class="btn btn-primary">Kembali ke Dashboard</a>';
            echo '</div></div></div></div></div></body></html>';
            exit;
        }
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('verify_csrf')) {
    function verify_csrf(): void
    {
        $submitted = (string)($_POST['csrf_token'] ?? '');
        $expected = (string)($_SESSION['csrf_token'] ?? '');
        if ($expected === '' || !hash_equals($expected, $submitted)) {
            http_response_code(403);
            set_flash('danger', 'Sesi formulir tidak valid atau kedaluwarsa. Silakan ulangi.');
            redirect($_SERVER['REQUEST_URI'] ?? 'index.php');
        }
    }
}
