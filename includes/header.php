<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';

$pageTitle = $pageTitle ?? 'DentaCare - Manajemen Klinik Gigi';
$includePrintCss = $includePrintCss ?? false;
$user = current_user();
$currentUri = $_SERVER['REQUEST_URI'] ?? '';

$roleMenus = [
    'pasien' => [
        ['label' => 'Dashboard', 'path' => 'pasien/dashboard.php'],
        ['label' => 'Booking Jadwal', 'path' => 'pasien/booking.php'],
        ['label' => 'Riwayat & Tagihan', 'path' => 'pasien/riwayat.php'],
    ],
    'resepsionis' => [
        ['label' => 'Antrean Hari Ini', 'path' => 'resepsionis/antrean.php'],
        ['label' => 'Janji Temu & Pengingat', 'path' => 'resepsionis/janji_temu.php'],
        ['label' => 'Polis Asuransi', 'path' => 'resepsionis/polis.php'],
    ],
    'dokter' => [
        ['label' => 'Antrean Pasien', 'path' => 'dokter/antrean.php'],
        ['label' => 'Cari Pasien', 'path' => 'dokter/cari_pasien.php'],
    ],
    'kasir' => [
        ['label' => 'Daftar Tagihan', 'path' => 'kasir/tagihan.php'],
        ['label' => 'Klaim Asuransi', 'path' => 'kasir/klaim.php'],
    ],
    'penjamin' => [
        ['label' => 'Verifikasi Klaim', 'path' => 'penjamin/klaim.php'],
    ],
    'manajer' => [
        ['label' => 'Dashboard', 'path' => 'manajer/dashboard.php'],
        ['label' => 'Pengguna & Staf', 'path' => 'manajer/pengguna.php'],
        ['label' => 'Jadwal Praktik', 'path' => 'manajer/master_jadwal.php'],
        ['label' => 'Tindakan', 'path' => 'manajer/master_tindakan.php'],
        ['label' => 'Obat', 'path' => 'manajer/master_obat.php'],
        ['label' => 'Asuransi', 'path' => 'manajer/master_asuransi.php'],
    ],
];

$navItems = $user ? ($roleMenus[$user['peran']] ?? []) : [];
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
  <?php if ($includePrintCss): ?>
    <link href="<?= e(url('assets/css/print.css')) ?>" rel="stylesheet">
  <?php endif; ?>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark navbar-dentacare shadow-sm no-print">
  <div class="container">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e(url($user ? dashboard_path_for_role($user['peran']) : 'index.php')) ?>">
      <i class="bi bi-heart-pulse-fill"></i>
      <span>DentaCare</span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <?php foreach ($navItems as $item): ?>
          <?php $isActive = str_contains($currentUri, $item['path']); ?>
          <li class="nav-item">
            <a class="nav-link<?= $isActive ? ' active fw-semibold' : '' ?>" href="<?= e(url($item['path'])) ?>">
              <?= e($item['label']) ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
      <div class="d-flex align-items-center gap-2">
        <?php if ($user): ?>
          <span class="text-white-50 small me-2">
            <i class="bi bi-person-circle me-1"></i>
            <strong class="text-white"><?= e($user['nama_tampil']) ?></strong>
            <span class="badge bg-light text-dark ms-1 text-uppercase"><?= e($user['peran']) ?></span>
          </span>
          <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline-light btn-sm">
            <i class="bi bi-box-arrow-right me-1"></i>Keluar
          </a>
        <?php else: ?>
          <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-light btn-sm">Masuk</a>
          <a href="<?= e(url('register.php')) ?>" class="btn btn-light btn-sm text-teal fw-semibold">Daftar Pasien</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<main class="container py-4">
  <?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show no-print" role="alert">
      <?= e($flash['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endif; ?>
