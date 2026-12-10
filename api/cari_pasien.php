<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/middleware/auth.php';
require_role(['dokter', 'resepsionis', 'kasir', 'manajer']);

header('Content-Type: application/json; charset=UTF-8');

$q = trim((string)($_GET['q'] ?? ''));

if ($q === '') {
    $st = $pdo->query(
        'SELECT pasien_id, no_rm, nik, nama, tanggal_lahir, telepon
         FROM pasien
         ORDER BY pasien_id DESC
         LIMIT 15'
    );
    echo json_encode(['ok' => true, 'results' => $st->fetchAll()]);
    exit;
}

$like = '%' . $q . '%';
$st = $pdo->prepare(
    'SELECT pasien_id, no_rm, nik, nama, tanggal_lahir, telepon
     FROM pasien
     WHERE no_rm LIKE ? OR nik LIKE ? OR nama LIKE ?
     ORDER BY nama ASC
     LIMIT 20'
);
$st->execute([$like, $like, $like]);

echo json_encode([
    'ok'      => true,
    'results' => $st->fetchAll(),
]);
