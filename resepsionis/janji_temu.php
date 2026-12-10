<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['resepsionis']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'kirim_pengingat_besok') {
        $st = $pdo->prepare(
            "INSERT INTO pengingat (kunjungan_id, waktu_kirim, saluran, status_kirim)
             SELECT k.kunjungan_id, NOW(), 'web', 'terkirim'
             FROM kunjungan k
             WHERE k.tanggal = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
               AND k.status = 'terjadwal'
               AND NOT EXISTS (
                   SELECT 1 FROM pengingat pg WHERE pg.kunjungan_id = k.kunjungan_id
               )"
        );
        $st->execute();
        $sentCount = $st->rowCount();
        if ($sentCount > 0) {
            set_flash('success', "Berhasil mengirim {$sentCount} pengingat jadwal untuk kunjungan besok.");
        } else {
            set_flash('info', 'Semua jadwal kunjungan besok sudah memiliki log pengingat atau belum ada jadwal besok.');
        }
        redirect('resepsionis/janji_temu.php');
    }

    if ($action === 'tambah') {
        $pasienId = (int)($_POST['pasien_id'] ?? 0);
        $dokterId = (int)($_POST['dokter_id'] ?? 0);
        $tanggal  = trim((string)($_POST['tanggal'] ?? ''));
        $jam      = trim((string)($_POST['jam'] ?? ''));
        if (strlen($jam) === 5) {
            $jam .= ':00';
        }

        if ($pasienId <= 0 || $dokterId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !preg_match('/^\d{2}:\d{2}:\d{2}$/', $jam)) {
            set_flash('danger', 'Data janji temu tidak lengkap.');
            redirect('resepsionis/janji_temu.php');
        }

        $hari = hari_indonesia($tanggal);
        $stJadwal = $pdo->prepare(
            'SELECT jadwal_id FROM jadwal_praktik WHERE dokter_id = ? AND hari = ? AND ? >= jam_mulai AND ? < jam_selesai LIMIT 1'
        );
        $stJadwal->execute([$dokterId, $hari, $jam, $jam]);
        if (!$stJadwal->fetch()) {
            set_flash('danger', 'Jam yang dipilih berada di luar jadwal praktik dokter pada hari ' . $hari . '.');
            redirect('resepsionis/janji_temu.php');
        }

        try {
            $pdo->beginTransaction();
            $stDup = $pdo->prepare(
                "SELECT kunjungan_id FROM kunjungan WHERE dokter_id = ? AND tanggal = ? AND jam = ? AND status != 'dibatalkan' LIMIT 1 FOR UPDATE"
            );
            $stDup->execute([$dokterId, $tanggal, $jam]);
            if ($stDup->fetch()) {
                $pdo->rollBack();
                set_flash('danger', 'Slot dokter pada tanggal & jam tersebut sudah terisi.');
                redirect('resepsionis/janji_temu.php');
            }

            $pdo->prepare(
                "INSERT INTO kunjungan (pasien_id, dokter_id, tanggal, jam, nomor_antrean, status)
                 VALUES (?, ?, ?, ?, NULL, 'terjadwal')"
            )->execute([$pasienId, $dokterId, $tanggal, $jam]);
            $pdo->commit();
            set_flash('success', 'Janji temu berhasil ditambahkan.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('danger', 'Gagal menambahkan janji temu.');
        }
        redirect('resepsionis/janji_temu.php');
    }

    if ($action === 'batalkan') {
        $kunjunganId = (int)($_POST['kunjungan_id'] ?? 0);
        $st = $pdo->prepare("UPDATE kunjungan SET status = 'dibatalkan' WHERE kunjungan_id = ? AND status = 'terjadwal'");
        $st->execute([$kunjunganId]);
        set_flash($st->rowCount() > 0 ? 'success' : 'warning', $st->rowCount() > 0 ? 'Janji temu dibatalkan.' : 'Hanya status terjadwal yang dapat dibatalkan.');
        redirect('resepsionis/janji_temu.php');
    }
}

$filterTanggal = trim((string)($_GET['tanggal'] ?? ''));
$whereSql = '';
$params = [];
if ($filterTanggal !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filterTanggal)) {
    $whereSql = 'WHERE k.tanggal = ?';
    $params[] = $filterTanggal;
}

$stJanji = $pdo->prepare(
    "SELECT k.*, p.no_rm, p.nama AS pasien_nama, p.telepon, d.nama AS dokter_nama,
            (SELECT COUNT(*) FROM pengingat pg WHERE pg.kunjungan_id = k.kunjungan_id) AS jml_pengingat
     FROM kunjungan k
     JOIN pasien p ON p.pasien_id = k.pasien_id
     JOIN dokter d ON d.dokter_id = k.dokter_id
     $whereSql
     ORDER BY k.tanggal DESC, k.jam ASC
     LIMIT 100"
);
$stJanji->execute($params);
$janjiList = $stJanji->fetchAll();

$pasienList = $pdo->query('SELECT pasien_id, no_rm, nama FROM pasien ORDER BY nama ASC')->fetchAll();
$dokterList = $pdo->query('SELECT dokter_id, nama FROM dokter ORDER BY nama ASC')->fetchAll();
$logPengingat = $pdo->query(
    'SELECT pg.*, k.tanggal, k.jam, p.nama AS pasien_nama
     FROM pengingat pg
     JOIN kunjungan k ON k.kunjungan_id = pg.kunjungan_id
     JOIN pasien p ON p.pasien_id = k.pasien_id
     ORDER BY pg.waktu_kirim DESC
     LIMIT 15'
)->fetchAll();

$pageTitle = 'Janji Temu & Pengingat - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
  <h3 class="fw-bold text-teal mb-0"><i class="bi bi-calendar2-week me-2"></i>Manajemen Janji Temu & Pengingat</h3>
  <form method="POST" action="<?= e(url('resepsionis/janji_temu.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="kirim_pengingat_besok">
    <button type="submit" class="btn btn-warning fw-semibold">
      <i class="bi bi-bell-fill me-1"></i>Kirim Pengingat Besok
    </button>
  </form>
</div>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card mb-4">
      <div class="card-header bg-white fw-semibold">Buat Janji Temu Baru</div>
      <div class="card-body">
        <form method="POST" action="<?= e(url('resepsionis/janji_temu.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="tambah">
          <div class="mb-3">
            <label class="form-label">Pasien</label>
            <select name="pasien_id" class="form-select" required>
              <option value="">-- Pilih Pasien --</option>
              <?php foreach ($pasienList as $p): ?>
                <option value="<?= (int)$p['pasien_id'] ?>"><?= e($p['no_rm'] . ' - ' . $p['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Dokter</label>
            <select name="dokter_id" id="resDokter" class="form-select" required>
              <option value="">-- Pilih Dokter --</option>
              <?php foreach ($dokterList as $d): ?>
                <option value="<?= (int)$d['dokter_id'] ?>"><?= e($d['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Tanggal</label>
            <input type="date" name="tanggal" id="resTanggal" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Slot Jam</label>
            <select name="jam" id="resJam" class="form-select" required>
              <option value="">-- Pilih dokter & tanggal dulu --</option>
            </select>
          </div>
          <button type="submit" class="btn btn-primary w-100">Simpan Janji Temu</button>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header bg-white fw-semibold">Log Pengingat Terkirim</div>
      <div class="card-body p-0">
        <ul class="list-group list-group-flush small">
          <?php if (empty($logPengingat)): ?>
            <li class="list-group-item text-muted text-center py-3">Belum ada log pengingat.</li>
          <?php else: ?>
            <?php foreach ($logPengingat as $lg): ?>
              <li class="list-group-item d-flex justify-content-between align-items-start">
                <div>
                  <div class="fw-semibold"><?= e($lg['pasien_nama']) ?></div>
                  <div class="text-muted">Jadwal: <?= e(date('d/m/Y', strtotime($lg['tanggal']))) ?> <?= e(substr($lg['jam'], 0, 5)) ?> (<?= e($lg['saluran']) ?>)</div>
                </div>
                <?= status_badge($lg['status_kirim']) ?>
              </li>
            <?php endforeach; ?>
          <?php endif; ?>
        </ul>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-semibold">Daftar Janji Temu</span>
        <form method="GET" action="<?= e(url('resepsionis/janji_temu.php')) ?>" class="d-flex gap-2">
          <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= e($filterTanggal) ?>">
          <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
          <?php if ($filterTanggal !== ''): ?>
            <a href="<?= e(url('resepsionis/janji_temu.php')) ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
          <?php endif; ?>
        </form>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Jadwal</th>
                <th>Pasien</th>
                <th>Dokter</th>
                <th>Status</th>
                <th>Pengingat</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($janjiList)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada janji temu.</td></tr>
              <?php else: ?>
                <?php foreach ($janjiList as $j): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e(date('d/m/Y', strtotime($j['tanggal']))) ?></div>
                      <div class="small text-muted"><?= e(substr($j['jam'], 0, 5)) ?></div>
                    </td>
                    <td>
                      <div class="fw-semibold"><?= e($j['pasien_nama']) ?></div>
                      <div class="small text-muted"><?= e($j['no_rm']) ?> &bull; <?= e($j['telepon']) ?></div>
                    </td>
                    <td><?= e($j['dokter_nama']) ?></td>
                    <td><?= status_badge($j['status']) ?></td>
                    <td>
                      <?= (int)$j['jml_pengingat'] > 0 ? '<span class="badge bg-success-subtle text-success">Sudah dikirim</span>' : '<span class="text-muted small">Belum</span>' ?>
                    </td>
                    <td class="text-end">
                      <?php if ($j['status'] === 'terjadwal'): ?>
                        <form method="POST" action="<?= e(url('resepsionis/janji_temu.php')) ?>" class="d-inline" onsubmit="return confirm('Batalkan janji temu ini?')">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="batalkan">
                          <input type="hidden" name="kunjungan_id" value="<?= (int)$j['kunjungan_id'] ?>">
                          <button type="submit" class="btn btn-sm btn-outline-danger">Batalkan</button>
                        </form>
                      <?php else: ?>
                        <span class="text-muted small">-</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const resDokter = document.getElementById('resDokter');
const resTanggal = document.getElementById('resTanggal');
const resJam = document.getElementById('resJam');
const slotApi = <?= json_encode(url('api/slot_dokter.php')) ?>;

async function refreshResSlots() {
  if (!resDokter.value || !resTanggal.value) return;
  resJam.innerHTML = '<option value="">Memuat...</option>';
  try {
    const r = await fetch(`${slotApi}?dokter_id=${encodeURIComponent(resDokter.value)}&tanggal=${encodeURIComponent(resTanggal.value)}`);
    const d = await r.json();
    resJam.innerHTML = '';
    const available = (d.slots || []).filter(s => s.tersedia);
    if (available.length === 0) {
      resJam.innerHTML = '<option value="">Tidak ada slot tersedia</option>';
      return;
    }
    available.forEach(s => {
      const opt = document.createElement('option');
      opt.value = s.jam;
      opt.textContent = s.label + ' WIB';
      resJam.appendChild(opt);
    });
  } catch (e) {
    resJam.innerHTML = '<option value="">Gagal memuat slot</option>';
  }
}
resDokter.addEventListener('change', refreshResSlots);
resTanggal.addEventListener('change', refreshResSlots);
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
