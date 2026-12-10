<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_once dirname(__DIR__) . '/includes/billing_helper.php';
require_role(['penjamin']);

$allowedStatuses = ['diajukan', 'diproses', 'disetujui', 'ditolak'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $klaimId    = (int)($_POST['klaim_id'] ?? 0);
    $statusBaru = trim((string)($_POST['status_klaim'] ?? ''));

    if ($klaimId <= 0 || !in_array($statusBaru, $allowedStatuses, true)) {
        set_flash('danger', 'Permintaan pembaruan status klaim tidak valid.');
        redirect('penjamin/klaim.php');
    }

    try {
        $pdo->beginTransaction();

        $st = $pdo->prepare(
            'SELECT ka.klaim_id, ka.status_klaim, t.kunjungan_id
             FROM klaim_asuransi ka
             JOIN tagihan t ON t.tagihan_id = ka.tagihan_id
             WHERE ka.klaim_id = ? LIMIT 1 FOR UPDATE'
        );
        $st->execute([$klaimId]);
        $klaim = $st->fetch();
        if (!$klaim) {
            throw new RuntimeException('Klaim tidak ditemukan.');
        }

        $pdo->prepare('UPDATE klaim_asuransi SET status_klaim = ? WHERE klaim_id = ?')
            ->execute([$statusBaru, $klaimId]);

        $kunjunganId = (int)$klaim['kunjungan_id'];
        $msg = 'Status klaim berhasil diubah menjadi ' . $statusBaru . '.';

        if ($statusBaru === 'disetujui') {
            $lunas = sync_kunjungan_lunas($pdo, $kunjunganId);
            if ($lunas) {
                $msg .= ' Tagihan kunjungan tertutup penuh dan status kunjungan menjadi selesai.';
            }
        }

        $pdo->commit();
        set_flash('success', $msg);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Gagal memperbarui status klaim: ' . $e->getMessage());
    }
    redirect('penjamin/klaim.php');
}

$filterAsuransi = trim((string)($_GET['nama_asuransi'] ?? ''));
$filterStatus   = trim((string)($_GET['status_klaim'] ?? ''));

$where = [];
$params = [];
if ($filterAsuransi !== '') {
    $where[] = 'a.nama_asuransi = ?';
    $params[] = $filterAsuransi;
}
if ($filterStatus !== '' && in_array($filterStatus, $allowedStatuses, true)) {
    $where[] = 'ka.status_klaim = ?';
    $params[] = $filterStatus;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stKlaim = $pdo->prepare(
    "SELECT ka.*, t.kunjungan_id, k.tanggal AS tanggal_kunjungan, k.status AS status_kunjungan,
            p.no_rm, p.nama AS pasien_nama, d.nama AS dokter_nama,
            pl.nomor_polis, a.nama_asuransi
     FROM klaim_asuransi ka
     JOIN tagihan t ON t.tagihan_id = ka.tagihan_id
     JOIN kunjungan k ON k.kunjungan_id = t.kunjungan_id
     JOIN pasien p ON p.pasien_id = k.pasien_id
     JOIN dokter d ON d.dokter_id = k.dokter_id
     JOIN polis pl ON pl.polis_id = ka.polis_id
     JOIN asuransi a ON a.asuransi_id = pl.asuransi_id
     $whereSql
     ORDER BY FIELD(ka.status_klaim, 'diajukan', 'diproses', 'disetujui', 'ditolak'), ka.klaim_id DESC"
);
$stKlaim->execute($params);
$klaimList = $stKlaim->fetchAll();

$asuransiList = $pdo->query('SELECT DISTINCT nama_asuransi FROM asuransi ORDER BY nama_asuransi ASC')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Verifikasi Klaim Penjamin - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <h3 class="fw-bold text-teal mb-0"><i class="bi bi-shield-check me-2"></i>Verifikasi Klaim Asuransi</h3>
  <form method="GET" action="<?= e(url('penjamin/klaim.php')) ?>" class="d-flex flex-wrap gap-2">
    <select name="nama_asuransi" class="form-select form-select-sm" style="width:auto;">
      <option value="">Semua Asuransi</option>
      <?php foreach ($asuransiList as $namaAs): ?>
        <option value="<?= e($namaAs) ?>" <?= $filterAsuransi === $namaAs ? 'selected' : '' ?>><?= e($namaAs) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="status_klaim" class="form-select form-select-sm" style="width:auto;">
      <option value="">Semua Status</option>
      <?php foreach ($allowedStatuses as $stOpt): ?>
        <option value="<?= e($stOpt) ?>" <?= $filterStatus === $stOpt ? 'selected' : '' ?>><?= e(ucfirst($stOpt)) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-sm btn-primary">Filter</button>
    <?php if ($filterAsuransi !== '' || $filterStatus !== ''): ?>
      <a href="<?= e(url('penjamin/klaim.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
    <?php endif; ?>
  </form>
</div>

<?php if (empty($klaimList)): ?>
  <div class="card"><div class="card-body text-center text-muted py-4">Tidak ada data klaim asuransi untuk filter yang dipilih.</div></div>
<?php else: ?>
  <div class="d-flex flex-column gap-3">
    <?php foreach ($klaimList as $kl): ?>
      <?php $summary = get_kunjungan_billing_summary($pdo, (int)$kl['kunjungan_id']); ?>
      <div class="card">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <strong>#KLAIM-<?= (int)$kl['klaim_id'] ?></strong> &bull;
            <span class="text-teal fw-semibold"><?= e($kl['nama_asuransi']) ?></span>
            <span class="text-muted small">(Polis: <code><?= e($kl['nomor_polis']) ?></code>)</span>
          </div>
          <div class="d-flex align-items-center gap-2">
            <span class="small text-muted">Diajukan: <?= e(date('d/m/Y', strtotime($kl['tanggal_ajuan']))) ?></span>
            <?= status_badge($kl['status_klaim']) ?>
          </div>
        </div>
        <div class="card-body">
          <div class="row g-3 align-items-center">
            <div class="col-md-7">
              <div class="small mb-2">
                <strong>Pasien:</strong> <?= e($kl['pasien_nama']) ?> (<?= e($kl['no_rm']) ?>) &bull;
                <strong>Dokter:</strong> <?= e($kl['dokter_nama']) ?> &bull;
                <strong>Kunjungan:</strong> <?= e(date('d/m/Y', strtotime($kl['tanggal_kunjungan']))) ?> <?= status_badge($kl['status_kunjungan']) ?>
              </div>
              <?php if ($summary): ?>
                <div class="bg-light rounded p-2 small">
                  <div class="fw-semibold mb-1">Ringkasan Tindakan &amp; Tagihan (Total: <?= e(format_rupiah($summary['total_tagihan'])) ?>)</div>
                  <?php if (!empty($summary['tindakan_items'])): ?>
                    <div>Tindakan: <?= e(implode(', ', array_map(static fn($t) => $t['nama_tindakan'] . ' x' . $t['jumlah'], $summary['tindakan_items']))) ?></div>
                  <?php endif; ?>
                  <?php if (!empty($summary['resep_items'])): ?>
                    <div>Obat: <?= e(implode(', ', array_map(static fn($r) => $r['nama_obat'] . ' x' . $r['jumlah'], $summary['resep_items']))) ?></div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
            <div class="col-md-5 text-md-end">
              <div class="text-muted small">Nominal Klaim Diajukan</div>
              <div class="fs-4 fw-bold text-teal mb-2"><?= e(format_rupiah($kl['jumlah_klaim'])) ?></div>
              <form method="POST" action="<?= e(url('penjamin/klaim.php')) ?>" class="d-inline-flex gap-2 align-items-center flex-wrap justify-content-md-end">
                <?= csrf_field() ?>
                <input type="hidden" name="klaim_id" value="<?= (int)$kl['klaim_id'] ?>">
                <select name="status_klaim" class="form-select form-select-sm" style="width:auto;">
                  <?php foreach ($allowedStatuses as $stOpt): ?>
                    <option value="<?= e($stOpt) ?>" <?= $kl['status_klaim'] === $stOpt ? 'selected' : '' ?>>
                      <?= e(ucfirst($stOpt)) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-primary">Simpan Status</button>
              </form>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
