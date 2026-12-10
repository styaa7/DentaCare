<?php
declare(strict_types=1);

/**
 * Konfigurasi koneksi database PDO dan helper umum aplikasi DentaCare.
 * Mendukung environment variable container (Docker/SJK) maupun file .env lokal.
 */

if (!function_exists('load_env_file')) {
    function load_env_file(string $envPath): array
    {
        $vars = [];
        if (!is_file($envPath) || !is_readable($envPath)) {
            return $vars;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return $vars;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'"))
            ) {
                $val = substr($val, 1, -1);
            }
            if ($key !== '') {
                $vars[$key] = $val;
            }
        }

        return $vars;
    }
}

if (!function_exists('env_value')) {
    function env_value(string $key, string $default = ''): string
    {
        static $fileEnv = null;
        if ($fileEnv === null) {
            $fileEnv = load_env_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
        }

        $envVal = getenv($key);
        if ($envVal !== false && $envVal !== '') {
            return (string)$envVal;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string)$_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return (string)$_SERVER[$key];
        }
        if (array_key_exists($key, $fileEnv)) {
            return $fileEnv[$key];
        }

        return $default;
    }
}

if (!function_exists('e')) {
    function e($str): string
    {
        return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('app_base_path')) {
    function app_base_path(): string
    {
        $configured = env_value('APP_BASE_PATH', '');
        if ($configured !== '') {
            return '/' . trim($configured, '/');
        }

        $projectRoot = realpath(dirname(__DIR__));
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');

        if ($projectRoot !== false && $docRoot !== false) {
            $normProject = str_replace('\\', '/', $projectRoot);
            $normDoc = rtrim(str_replace('\\', '/', $docRoot), '/');
            if ($normDoc !== '' && stripos($normProject, $normDoc) === 0) {
                $rel = substr($normProject, strlen($normDoc));
                $rel = '/' . trim((string)$rel, '/');
                return $rel === '/' ? '' : $rel;
            }
        }

        return '';
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = app_base_path();
        $clean = ltrim($path, '/');
        if ($clean === '') {
            return $base === '' ? '/' : $base . '/';
        }
        return $base . '/' . $clean;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path): void
    {
        $target = (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/'))
            ? $path
            : url($path);
        header('Location: ' . $target);
        exit;
    }
}

if (!function_exists('set_flash')) {
    function set_flash(string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['flash'] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('get_flash')) {
    function get_flash(): ?array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['flash'])) {
            return null;
        }
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
}

if (!function_exists('format_rupiah')) {
    function format_rupiah($amount): string
    {
        return 'Rp ' . number_format((float)$amount, 0, ',', '.');
    }
}

if (!function_exists('hari_indonesia')) {
    function hari_indonesia(string $date): string
    {
        $map = [
            1 => 'senin',
            2 => 'selasa',
            3 => 'rabu',
            4 => 'kamis',
            5 => 'jumat',
            6 => 'sabtu',
            7 => 'minggu',
        ];
        $ts = strtotime($date);
        if ($ts === false) {
            return '';
        }
        $dayNum = (int)date('N', $ts);
        return $map[$dayNum] ?? '';
    }
}

if (!function_exists('status_badge')) {
    function status_badge(string $status): string
    {
        $styles = [
            'terjadwal'           => ['bg-primary', 'Terjadwal'],
            'menunggu'            => ['bg-warning text-dark', 'Menunggu'],
            'diperiksa'           => ['bg-info text-dark', 'Diperiksa'],
            'menunggu_pembayaran' => ['bg-orange text-white', 'Menunggu Pembayaran'],
            'selesai'             => ['bg-success', 'Selesai'],
            'dibatalkan'          => ['bg-secondary', 'Dibatalkan'],
            'tidak_hadir'         => ['bg-danger', 'Tidak Hadir'],
            'diajukan'            => ['bg-primary', 'Diajukan'],
            'diproses'            => ['bg-warning text-dark', 'Diproses'],
            'disetujui'           => ['bg-success', 'Disetujui'],
            'ditolak'             => ['bg-danger', 'Ditolak'],
            'terkirim'            => ['bg-success', 'Terkirim'],
            'gagal'               => ['bg-danger', 'Gagal'],
            'lunas'               => ['bg-success', 'Lunas'],
            'belum_lunas'         => ['bg-danger', 'Belum Lunas'],
        ];

        $cfg = $styles[$status] ?? ['bg-secondary', ucwords(str_replace('_', ' ', $status))];
        return '<span class="badge ' . $cfg[0] . '">' . e($cfg[1]) . '</span>';
    }
}

$dbHost = env_value('DB_HOST', '127.0.0.1');
$dbPort = env_value('DB_PORT', '3306');
$dbName = env_value('DB_NAME', 'dentacare');
$dbUser = env_value('DB_USER', 'root');
$dbPass = env_value('DB_PASS', '');

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $ex) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Kesalahan Database</title></head><body style="font-family:sans-serif;padding:2rem;">';
    echo '<h2>Koneksi Database Gagal</h2><p>Pastikan server MySQL/MariaDB aktif dan konfigurasi database pada <code>.env</code> atau environment variable sudah benar.</p>';
    echo '</body></html>';
    exit;
}
