<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['dokter']);

$dokterId = (int)($_SESSION['dokter_id'] ?? 0);
$kunjunganId = (int)($_GET['kunjungan_id'] ?? $_POST['kunjungan_id'] ?? 0);

if ($kunjunganId <= 0) {
    set_flash('warning', 'Pilih pasien dari daftar antrean terlebih dahulu.');
    redirect('dokter/antrean.php');
}

$stKunj = $pdo->prepare(
    'SELECT k.*, p.no_rm, p.nik, p.nama AS pasien_nama, p.tanggal_lahir, p.telepon
     FROM kunjungan k
     JOIN pasien p ON p.pasien_id = k.pasien_id
     WHERE k.kunjungan_id = ? AND k.dokter_id = ?
     LIMIT 1'
);
$stKunj->execute([$kunjunganId, $dokterId]);
$kunjungan = $stKunj->fetch();

if (!$kunjungan) {
    set_flash('danger', 'Data kunjungan tidak ditemukan untuk dokter ini.');
    redirect('dokter/antrean.php');
}

if (!in_array($kunjungan['status'], ['menunggu', 'diperiksa'], true)) {
    set_flash('warning', 'Kunjungan ini sudah selesai diperiksa atau tidak aktif (status: ' . $kunjungan['status'] . ').');
    redirect('dokter/antrean.php');
}

if ($kunjungan['status'] === 'menunggu') {
    $pdo->prepare("UPDATE kunjungan SET status = 'diperiksa' WHERE kunjungan_id = ?")->execute([$kunjunganId]);
    $kunjungan['status'] = 'diperiksa';
}

$allowedToothStates = ['sehat', 'karies', 'tambal', 'cabut', 'hilang'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $keluhan       = trim((string)($_POST['keluhan'] ?? ''));
    $diagnosis     = trim((string)($_POST['diagnosis'] ?? ''));
    $catatanDokter = trim((string)($_POST['catatan_dokter'] ?? ''));
    $odonRaw       = (string)($_POST['odontogram_json'] ?? '{}');

    $tindakanIds = $_POST['tindakan_id'] ?? [];
    $tindakanQty = $_POST['tindakan_jumlah'] ?? [];
    $obatIds     = $_POST['obat_id'] ?? [];
    $obatQty     = $_POST['obat_jumlah'] ?? [];
    $obatAturan  = $_POST['obat_aturan'] ?? [];

    if ($keluhan === '') {
        set_flash('danger', 'Keluhan pasien wajib diisi.');
        redirect('dokter/periksa.php?kunjungan_id=' . $kunjunganId);
    }

    $odonDecoded = json_decode($odonRaw, true);
    $odonClean = [];
    if (is_array($odonDecoded)) {
        foreach ($odonDecoded as $toothCode => $state) {
            if (preg_match('/^[1-4][1-8]$/', (string)$toothCode) && in_array($state, $allowedToothStates, true)) {
                $odonClean[(string)$toothCode] = $state;
            }
        }
    }

    $catatanJson = json_encode([
        'odontogram'     => $odonClean,
        'catatan_dokter' => $catatanDokter,
    ], JSON_UNESCAPED_UNICODE);

    // Gabungkan tindakan duplikat
    $tindakanMap = [];
    if (is_array($tindakanIds)) {
        foreach ($tindakanIds as $idx => $tid) {
            $tidInt = (int)$tid;
            $qty = max(1, (int)($tindakanQty[$idx] ?? 1));
            if ($tidInt > 0) {
                $tindakanMap[$tidInt] = ($tindakanMap[$tidInt] ?? 0) + $qty;
            }
        }
    }

    // Gabungkan resep duplikat
    $obatMap = [];
    if (is_array($obatIds)) {
        foreach ($obatIds as $idx => $oid) {
            $oidInt = (int)$oid;
            $qty = max(1, (int)($obatQty[$idx] ?? 1));
            $aturan = trim((string)($obatAturan[$idx] ?? ''));
            if ($oidInt > 0) {
                if ($aturan === '') {
                    $aturan = 'Sesuai anjuran dokter';
                }
                if (!isset($obatMap[$oidInt])) {
                    $obatMap[$oidInt] = ['jumlah' => 0, 'aturan' => $aturan];
                }
                $obatMap[$oidInt]['jumlah'] += $qty;
                $obatMap[$oidInt]['aturan'] = $aturan;
            }
        }
    }

    try {
        $pdo->beginTransaction();

        // 1. Rekam Medis
        $stCekRm = $pdo->prepare('SELECT rekam_id FROM rekam_medis WHERE kunjungan_id = ? LIMIT 1');
        $stCekRm->execute([$kunjunganId]);
        if ($stCekRm->fetch()) {
            $pdo->prepare('UPDATE rekam_medis SET keluhan = ?, diagnosis = ?, catatan = ? WHERE kunjungan_id = ?')
                ->execute([$keluhan, $diagnosis !== '' ? $diagnosis : null, $catatanJson, $kunjunganId]);
        } else {
            $pdo->prepare('INSERT INTO rekam_medis (kunjungan_id, keluhan, diagnosis, catatan) VALUES (?, ?, ?, ?)')
                ->execute([$kunjunganId, $keluhan, $diagnosis !== '' ? $diagnosis : null, $catatanJson]);
        }

        // 2. Detail Tindakan (salin tarif saat ini ke harga_satuan)
        $pdo->prepare('DELETE FROM detail_tindakan WHERE kunjungan_id = ?')->execute([$kunjunganId]);
        $stTarif = $pdo->prepare('SELECT tarif FROM tindakan WHERE tindakan_id = ? LIMIT 1');
        $stInsDt = $pdo->prepare('INSERT INTO detail_tindakan (kunjungan_id, tindakan_id, jumlah, harga_satuan) VALUES (?, ?, ?, ?)');
        foreach ($tindakanMap as $tidInt => $qty) {
            $stTarif->execute([$tidInt]);
            $tarif = $stTarif->fetchColumn();
            if ($tarif === false) {
                throw new RuntimeException('Tindakan tidak valid.');
            }
            $stInsDt->execute([$kunjunganId, $tidInt, $qty, $tarif]);
        }

        // 3. Resep & pengurangan stok obat
        $pdo->prepare('DELETE FROM resep WHERE kunjungan_id = ?')->execute([$kunjunganId]);
        $stStok = $pdo->prepare('UPDATE obat SET stok = stok - ? WHERE obat_id = ? AND stok >= ?');
        $stInsResep = $pdo->prepare('INSERT INTO resep (kunjungan_id, obat_id, jumlah, aturan_pakai) VALUES (?, ?, ?, ?)');
        foreach ($obatMap as $oidInt => $item) {
            $stStok->execute([$item['jumlah'], $oidInt, $item['jumlah']]);
            if ($stStok->rowCount() === 0) {
                throw new RuntimeException('Stok obat tidak mencukupi untuk salah satu item resep.');
            }
            $stInsResep->execute([$kunjunganId, $oidInt, $item['jumlah'], $item['aturan']]);
        }

        // 4. Ubah status kunjungan menjadi menunggu_pembayaran
        $pdo->prepare("UPDATE kunjungan SET status = 'menunggu_pembayaran' WHERE kunjungan_id = ?")
            ->execute([$kunjunganId]);

        $pdo->commit();
        set_flash('success', 'Pemeriksaan selesai disimpan. Pasien diarahkan ke kasir (menunggu pembayaran).');
        redirect('dokter/antrean.php');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Gagal menyimpan pemeriksaan: ' . $e->getMessage());
        redirect('dokter/periksa.php?kunjungan_id=' . $kunjunganId);
    }
}

$stPrev = $pdo->prepare(
    'SELECT k.tanggal, d.nama AS dokter_nama, rm.keluhan, rm.diagnosis, rm.catatan
     FROM kunjungan k
     JOIN dokter d ON d.dokter_id = k.dokter_id
     JOIN rekam_medis rm ON rm.kunjungan_id = k.kunjungan_id
     WHERE k.pasien_id = ? AND k.kunjungan_id != ?
     ORDER BY k.tanggal DESC, k.jam DESC
     LIMIT 5'
);
$stPrev->execute([(int)$kunjungan['pasien_id'], $kunjunganId]);
$riwayatSebelumnya = $stPrev->fetchAll();

$tindakanList = $pdo->query('SELECT tindakan_id, nama_tindakan, tarif FROM tindakan ORDER BY nama_tindakan ASC')->fetchAll();
$obatList     = $pdo->query('SELECT obat_id, nama_obat, satuan, harga, stok FROM obat ORDER BY nama_obat ASC')->fetchAll();

$pageTitle = 'Pemeriksaan Pasien (EMR) - DentaCare';
$extraScripts = ['assets/js/odontogram.js'];
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h3 class="fw-bold text-teal mb-0"><i class="bi bi-clipboard2-pulse me-2"></i>Pemeriksaan &amp; Odontogram</h3>
    <div class="text-muted small">
      Pasien: <strong><?= e($kunjungan['pasien_nama']) ?></strong> (<?= e($kunjungan['no_rm']) ?>) &bull;
      Antrean #<?= (int)($kunjungan['nomor_antrean'] ?? 0) ?> &bull;
      Lahir: <?= e(date('d/m/Y', strtotime($kunjungan['tanggal_lahir']))) ?>
    </div>
  </div>
  <a href="<?= e(url('dokter/antrean.php')) ?>" class="btn btn-outline-secondary btn-sm">Kembali ke Antrean</a>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <form method="POST" action="<?= e(url('dokter/periksa.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="kunjungan_id" value="<?= $kunjunganId ?>">
      <input type="hidden" name="odontogram_json" id="odontogramJsonInput" value="{}">

      <div class="card mb-4">
        <div class="card-header bg-white fw-semibold">1. Anamnesis, Diagnosis &amp; Odontogram (FDI 32 Gigi)</div>
        <div class="card-body">
          <div class="mb-3">
            <label class="form-label">Keluhan Pasien <span class="text-danger">*</span></label>
            <textarea name="keluhan" class="form-control" rows="2" required placeholder="Contoh: Gigi geraham kanan bawah ngilu saat minum dingin..."></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Diagnosis</label>
            <input type="text" name="diagnosis" class="form-control" placeholder="Contoh: Pulpitis reversibel gigi 46">
          </div>

          <div class="mb-3">
            <label class="form-label d-block">Odontogram Interaktif (Klik gigi untuk ubah status)</label>
            <div class="btn-group btn-group-sm flex-wrap mb-2" role="group">
              <button type="button" class="btn btn-outline-secondary active" data-odon-tool="cycle">Putar Status</button>
              <button type="button" class="btn btn-outline-success" data-odon-tool="sehat">Sehat</button>
              <button type="button" class="btn btn-outline-danger" data-odon-tool="karies">Karies</button>
              <button type="button" class="btn btn-outline-primary" data-odon-tool="tambal">Tambal</button>
              <button type="button" class="btn btn-outline-warning" data-odon-tool="cabut">Cabut</button>
              <button type="button" class="btn btn-outline-dark" data-odon-tool="hilang">Hilang</button>
            </div>
            <div id="odontogramContainer" class="odontogram-wrapper"></div>
          </div>

          <div>
            <label class="form-label">Catatan Dokter</label>
            <textarea name="catatan_dokter" class="form-control" rows="2" placeholder="Saran kontrol, edukasi pasien, dll."></textarea>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
          <span>2. Detail Tindakan Medis</span>
          <button type="button" class="btn btn-sm btn-outline-primary" id="addTindakanBtn">+ Tambah Tindakan</button>
        </div>
        <div class="card-body" id="tindakanRows">
          <div class="row g-2 mb-2 tindakan-row">
            <div class="col-md-8">
              <select name="tindakan_id[]" class="form-select form-select-sm">
                <option value="">-- Tidak ada / Pilih tindakan --</option>
                <?php foreach ($tindakanList as $t): ?>
                  <option value="<?= (int)$t['tindakan_id'] ?>">
                    <?= e($t['nama_tindakan']) ?> (<?= e(format_rupiah($t['tarif'])) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <input type="number" name="tindakan_jumlah[]" min="1" value="1" class="form-control form-control-sm" placeholder="Jumlah">
            </div>
            <div class="col-md-1">
              <button type="button" class="btn btn-sm btn-outline-danger w-100 remove-row">&times;</button>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
          <span>3. Resep Obat</span>
          <button type="button" class="btn btn-sm btn-outline-primary" id="addObatBtn">+ Tambah Obat</button>
        </div>
        <div class="card-body" id="obatRows">
          <div class="row g-2 mb-2 obat-row">
            <div class="col-md-5">
              <select name="obat_id[]" class="form-select form-select-sm">
                <option value="">-- Tidak ada / Pilih obat --</option>
                <?php foreach ($obatList as $o): ?>
                  <option value="<?= (int)$o['obat_id'] ?>">
                    <?= e($o['nama_obat']) ?> (Stok: <?= (int)$o['stok'] ?> <?= e($o['satuan']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-2">
              <input type="number" name="obat_jumlah[]" min="1" value="1" class="form-control form-control-sm" placeholder="Jml">
            </div>
            <div class="col-md-4">
              <input type="text" name="obat_aturan[]" class="form-control form-control-sm" placeholder="Aturan pakai (mis. 3x1 sesudah makan)">
            </div>
            <div class="col-md-1">
              <button type="button" class="btn btn-sm btn-outline-danger w-100 remove-row">&times;</button>
            </div>
          </div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-lg w-100">
        <i class="bi bi-check2-circle me-1"></i>Simpan Rekam Medis &amp; Selesaikan Pemeriksaan
      </button>
    </form>
  </div>

  <div class="col-lg-4">
    <div class="card">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-clock-history me-1 text-teal"></i> Riwayat Medis Sebelumnya (Read-Only)
      </div>
      <div class="card-body">
        <?php if (empty($riwayatSebelumnya)): ?>
          <p class="text-muted small mb-0">Belum ada rekam medis terdahulu untuk pasien ini.</p>
        <?php else: ?>
          <div class="d-flex flex-column gap-3">
            <?php foreach ($riwayatSebelumnya as $prev): ?>
              <?php $prevJson = $prev['catatan'] ? json_decode((string)$prev['catatan'], true) : null; ?>
              <div class="border rounded p-2 bg-light small">
                <div class="fw-semibold text-teal"><?= e(date('d/m/Y', strtotime($prev['tanggal']))) ?> &bull; <?= e($prev['dokter_nama']) ?></div>
                <div><strong>Keluhan:</strong> <?= e($prev['keluhan']) ?></div>
                <div><strong>Diagnosis:</strong> <?= e($prev['diagnosis'] ?: '-') ?></div>
                <?php if (is_array($prevJson) && !empty($prevJson['catatan_dokter'])): ?>
                  <div><strong>Catatan:</strong> <?= e($prevJson['catatan_dokter']) ?></div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
function bindDynamicRows(containerId, rowClass, addBtnId) {
  const container = document.getElementById(containerId);
  const addBtn = document.getElementById(addBtnId);
  const templateHtml = container.querySelector('.' + rowClass).outerHTML;

  function attachRemove(rowEl) {
    const btn = rowEl.querySelector('.remove-row');
    if (btn) {
      btn.addEventListener('click', () => {
        if (container.querySelectorAll('.' + rowClass).length > 1) {
          rowEl.remove();
        } else {
          rowEl.querySelectorAll('select, input').forEach((el) => {
            if (el.type === 'number') el.value = '1';
            else el.value = '';
          });
        }
      });
    }
  }

  container.querySelectorAll('.' + rowClass).forEach(attachRemove);

  addBtn.addEventListener('click', () => {
    const temp = document.createElement('div');
    temp.innerHTML = templateHtml;
    const newRow = temp.firstElementChild;
    newRow.querySelectorAll('select, input').forEach((el) => {
      if (el.type === 'number') el.value = '1';
      else el.value = '';
    });
    container.appendChild(newRow);
    attachRemove(newRow);
  });
}

bindDynamicRows('tindakanRows', 'tindakan-row', 'addTindakanBtn');
bindDynamicRows('obatRows', 'obat-row', 'addObatBtn');
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
