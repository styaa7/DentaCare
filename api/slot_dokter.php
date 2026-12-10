<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['pasien', 'resepsionis', 'dokter', 'manajer']);

header('Content-Type: application/json; charset=UTF-8');

$dokterId = (int)($_GET['dokter_id'] ?? 0);
$tanggal  = trim((string)($_GET['tanggal'] ?? ''));

if ($dokterId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Parameter dokter_id dan tanggal wajib valid.']);
    exit;
}

$hari = hari_indonesia($tanggal);
if ($hari === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Format tanggal tidak valid.']);
    exit;
}

$stJadwal = $pdo->prepare(
    'SELECT jam_mulai, jam_selesai FROM jadwal_praktik WHERE dokter_id = ? AND hari = ? ORDER BY jam_mulai ASC'
);
$stJadwal->execute([$dokterId, $hari]);
$jadwalRows = $stJadwal->fetchAll();

$stBooked = $pdo->prepare(
    "SELECT jam FROM kunjungan WHERE dokter_id = ? AND tanggal = ? AND status != 'dibatalkan'"
);
$stBooked->execute([$dokterId, $tanggal]);
$bookedTimes = array_flip(array_map(static fn($r) => substr((string)$r['jam'], 0, 8), $stBooked->fetchAll()));

$slots = [];
$seen = [];
$nowDate = date('Y-m-d');
$nowTime = date('H:i:s');

foreach ($jadwalRows as $row) {
    $startTs = strtotime($tanggal . ' ' . $row['jam_mulai']);
    $endTs   = strtotime($tanggal . ' ' . $row['jam_selesai']);
    if ($startTs === false || $endTs === false) {
        continue;
    }

    for ($t = $startTs; $t < $endTs; $t += 1800) {
        $jamFull = date('H:i:s', $t);
        if (isset($seen[$jamFull])) {
            continue;
        }
        $seen[$jamFull] = true;

        $isPastToday = ($tanggal === $nowDate && $jamFull <= $nowTime);
        $isBooked = isset($bookedTimes[$jamFull]);

        $slots[] = [
            'jam'      => $jamFull,
            'label'    => date('H:i', $t),
            'tersedia' => !$isBooked && !$isPastToday,
            'alasan'   => $isBooked ? 'Sudah dipesan' : ($isPastToday ? 'Waktu lewat' : ''),
        ];
    }
}

echo json_encode([
    'ok'    => true,
    'hari'  => $hari,
    'slots' => $slots,
]);
