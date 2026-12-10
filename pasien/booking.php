<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['pasien']);

$pasienId = (int)($_SESSION['pasien_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $dokterId = (int)($_POST['dokter_id'] ?? 0);
    $tanggal  = trim((string)($_POST['tanggal'] ?? ''));
    $jam      = trim((string)($_POST['jam'] ?? ''));

    if (strlen($jam) === 5) {
        $jam .= ':00';
    }

    if ($dokterId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !preg_match('/^\d{2}:\d{2}:\d{2}$/', $jam)) {
        set_flash('danger', 'Silakan pilih dokter, tanggal, dan slot jam yang valid.');
        redirect('pasien/booking.php');
    }

    if ($tanggal < date('Y-m-d')) {
        set_flash('danger', 'Tanggal booking tidak boleh di masa lalu.');
        redirect('pasien/booking.php');
    }

    $hari = hari_indonesia($tanggal);
    $stJadwal = $pdo->prepare(
        'SELECT jadwal_id FROM jadwal_praktik WHERE dokter_id = ? AND hari = ? AND ? >= jam_mulai AND ? < jam_selesai LIMIT 1'
    );
    $stJadwal->execute([$dokterId, $hari, $jam, $jam]);
    if (!$stJadwal->fetch()) {
        set_flash('danger', 'Slot jam tidak sesuai dengan jadwal praktik dokter pada hari tersebut.');
        redirect('pasien/booking.php');
    }

    try {
        $pdo->beginTransaction();

        $stDup = $pdo->prepare(
            "SELECT kunjungan_id FROM kunjungan
             WHERE dokter_id = ? AND tanggal = ? AND jam = ? AND status != 'dibatalkan'
             LIMIT 1 FOR UPDATE"
        );
        $stDup->execute([$dokterId, $tanggal, $jam]);
        if ($stDup->fetch()) {
            $pdo->rollBack();
            set_flash('danger', 'Maaf, slot jam tersebut sudah dipesan pasien lain (anti double-booking). Silakan pilih jam lain.');
            redirect('pasien/booking.php');
        }

        $stIns = $pdo->prepare(
            "INSERT INTO kunjungan (pasien_id, dokter_id, tanggal, jam, nomor_antrean, status)
             VALUES (?, ?, ?, ?, NULL, 'terjadwal')"
        );
        $stIns->execute([$pasienId, $dokterId, $tanggal, $jam]);

        $pdo->commit();
        set_flash('success', 'Janji temu berhasil dibuat untuk tanggal ' . date('d/m/Y', strtotime($tanggal)) . ' pukul ' . substr($jam, 0, 5) . '.');
        redirect('pasien/dashboard.php');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Terjadi kesalahan saat menyimpan booking.');
        redirect('pasien/booking.php');
    }
}

$dokterList = $pdo->query('SELECT dokter_id, nama, spesialisasi FROM dokter ORDER BY nama ASC')->fetchAll();

$pageTitle = 'Booking Jadwal - DentaCare';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-calendar-plus text-teal me-1"></i> Pemesanan Jadwal Dokter Gigi
      </div>
      <div class="card-body p-4">
        <form method="POST" action="<?= e(url('pasien/booking.php')) ?>" id="bookingForm">
          <?= csrf_field() ?>
          <input type="hidden" name="jam" id="selectedJam" required>

          <div class="row g-3 mb-4">
            <div class="col-md-6">
              <label for="dokter_id" class="form-label">Pilih Dokter Gigi</label>
              <select name="dokter_id" id="dokter_id" class="form-select" required>
                <option value="">-- Pilih Dokter --</option>
                <?php foreach ($dokterList as $d): ?>
                  <option value="<?= (int)$d['dokter_id'] ?>">
                    <?= e($d['nama']) ?> (<?= e($d['spesialisasi'] ?: 'Umum') ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label for="tanggal" class="form-label">Tanggal Kunjungan</label>
              <input type="date" name="tanggal" id="tanggal" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
            </div>
          </div>

          <div class="mb-4">
            <label class="form-label d-block">Pilih Slot Jam Tersedia</label>
            <div id="slotContainer" class="p-3 bg-light rounded border text-muted small">
              Silakan pilih dokter dan tanggal terlebih dahulu untuk melihat slot praktik yang tersedia.
            </div>
          </div>

          <div class="d-flex justify-content-between">
            <a href="<?= e(url('pasien/dashboard.php')) ?>" class="btn btn-outline-secondary">Kembali</a>
            <button type="submit" id="submitBtn" class="btn btn-primary px-4" disabled>Konfirmasi Booking</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
const dokterEl = document.getElementById('dokter_id');
const tanggalEl = document.getElementById('tanggal');
const slotContainer = document.getElementById('slotContainer');
const selectedJamEl = document.getElementById('selectedJam');
const submitBtn = document.getElementById('submitBtn');
const slotApiUrl = <?= json_encode(url('api/slot_dokter.php')) ?>;

async function loadSlots() {
  selectedJamEl.value = '';
  submitBtn.disabled = true;

  const dokterId = dokterEl.value;
  const tanggal = tanggalEl.value;
  if (!dokterId || !tanggal) {
    slotContainer.innerHTML = '<span class="text-muted">Pilih dokter dan tanggal untuk melihat slot.</span>';
    return;
  }

  slotContainer.innerHTML = '<span class="text-muted">Memuat jadwal praktik...</span>';
  try {
    const res = await fetch(`${slotApiUrl}?dokter_id=${encodeURIComponent(dokterId)}&tanggal=${encodeURIComponent(tanggal)}`);
    const data = await res.json();
    if (!data.ok || !data.slots || data.slots.length === 0) {
      slotContainer.innerHTML = `<span class="text-warning-emphasis">Tidak ada jadwal praktik dokter pada hari <strong>${data.hari || ''}</strong>.</span>`;
      return;
    }

    const wrap = document.createElement('div');
    wrap.className = 'd-flex flex-wrap gap-2';
    data.slots.forEach((slot) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-sm slot-btn ' + (slot.tersedia ? 'btn-outline-primary' : 'btn-outline-secondary');
      btn.textContent = slot.label + (slot.tersedia ? '' : ` (${slot.alasan})`);
      btn.disabled = !slot.tersedia;
      if (slot.tersedia) {
        btn.addEventListener('click', () => {
          wrap.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
          selectedJamEl.value = slot.jam;
          submitBtn.disabled = false;
        });
      }
      wrap.appendChild(btn);
    });
    slotContainer.innerHTML = '';
    slotContainer.appendChild(wrap);
  } catch (err) {
    slotContainer.innerHTML = '<span class="text-danger">Gagal memuat slot praktik.</span>';
  }
}

dokterEl.addEventListener('change', loadSlots);
tanggalEl.addEventListener('change', loadSlots);
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
