<?php
declare(strict_types=1);

/**
 * Helper bersama untuk perhitungan tagihan, penerbitan tagihan tunggal, dan pelunasan kunjungan.
 */

function get_kunjungan_billing_summary(PDO $pdo, int $kunjunganId): ?array
{
    $st = $pdo->prepare(
        'SELECT k.*, p.no_rm, p.nik, p.nama AS pasien_nama, p.telepon,
                d.nama AS dokter_nama, d.spesialisasi,
                t.tagihan_id, t.tanggal_terbit
         FROM kunjungan k
         JOIN pasien p ON p.pasien_id = k.pasien_id
         JOIN dokter d ON d.dokter_id = k.dokter_id
         LEFT JOIN tagihan t ON t.kunjungan_id = k.kunjungan_id
         WHERE k.kunjungan_id = ?
         LIMIT 1'
    );
    $st->execute([$kunjunganId]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }

    $stTindakan = $pdo->prepare(
        'SELECT dt.tindakan_id, td.nama_tindakan, dt.jumlah, dt.harga_satuan,
                (dt.jumlah * dt.harga_satuan) AS subtotal
         FROM detail_tindakan dt
         JOIN tindakan td ON td.tindakan_id = dt.tindakan_id
         WHERE dt.kunjungan_id = ?'
    );
    $stTindakan->execute([$kunjunganId]);
    $tindakanItems = $stTindakan->fetchAll();

    $stResep = $pdo->prepare(
        'SELECT r.obat_id, o.nama_obat, o.satuan, o.harga, r.jumlah, r.aturan_pakai,
                (r.jumlah * o.harga) AS subtotal
         FROM resep r
         JOIN obat o ON o.obat_id = r.obat_id
         WHERE r.kunjungan_id = ?'
    );
    $stResep->execute([$kunjunganId]);
    $resepItems = $stResep->fetchAll();

    $totalTindakan = array_reduce($tindakanItems, static fn(float $acc, array $i): float => $acc + (float)$i['subtotal'], 0.0);
    $totalObat     = array_reduce($resepItems, static fn(float $acc, array $i): float => $acc + (float)$i['subtotal'], 0.0);
    $totalTagihan  = $totalTindakan + $totalObat;

    $pembayaranItems = [];
    $klaimItems      = [];
    $totalBayar      = 0.0;
    $totalKlaimOk    = 0.0;

    if (!empty($row['tagihan_id'])) {
        $tagihanId = (int)$row['tagihan_id'];
        $stBayar = $pdo->prepare('SELECT * FROM pembayaran WHERE tagihan_id = ? ORDER BY pembayaran_id ASC');
        $stBayar->execute([$tagihanId]);
        $pembayaranItems = $stBayar->fetchAll();
        $totalBayar = array_reduce($pembayaranItems, static fn(float $acc, array $i): float => $acc + (float)$i['jumlah_bayar'], 0.0);

        $stKlaim = $pdo->prepare(
            'SELECT ka.*, pl.nomor_polis, a.nama_asuransi
             FROM klaim_asuransi ka
             JOIN polis pl ON pl.polis_id = ka.polis_id
             JOIN asuransi a ON a.asuransi_id = pl.asuransi_id
             WHERE ka.tagihan_id = ?
             ORDER BY ka.klaim_id DESC'
        );
        $stKlaim->execute([$tagihanId]);
        $klaimItems = $stKlaim->fetchAll();
        foreach ($klaimItems as $kl) {
            if ($kl['status_klaim'] === 'disetujui') {
                $totalKlaimOk += (float)$kl['jumlah_klaim'];
            }
        }
    }

    $totalTertutup = $totalBayar + $totalKlaimOk;
    $sisaTagihan   = max(0.0, $totalTagihan - $totalTertutup);

    return [
        'kunjungan'        => $row,
        'tindakan_items'   => $tindakanItems,
        'resep_items'      => $resepItems,
        'pembayaran_items' => $pembayaranItems,
        'klaim_items'      => $klaimItems,
        'total_tindakan'   => $totalTindakan,
        'total_obat'       => $totalObat,
        'total_tagihan'    => $totalTagihan,
        'total_bayar'      => $totalBayar,
        'total_klaim_ok'   => $totalKlaimOk,
        'total_tertutup'   => $totalTertutup,
        'sisa_tagihan'     => $sisaTagihan,
    ];
}

function ensure_tagihan_exists(PDO $pdo, int $kunjunganId): int
{
    $st = $pdo->prepare('SELECT tagihan_id FROM tagihan WHERE kunjungan_id = ? LIMIT 1');
    $st->execute([$kunjunganId]);
    $existing = $st->fetchColumn();
    if ($existing !== false) {
        return (int)$existing;
    }

    $stIns = $pdo->prepare('INSERT INTO tagihan (kunjungan_id, tanggal_terbit) VALUES (?, CURDATE())');
    $stIns->execute([$kunjunganId]);
    return (int)$pdo->lastInsertId();
}

function sync_kunjungan_lunas(PDO $pdo, int $kunjunganId): bool
{
    $summary = get_kunjungan_billing_summary($pdo, $kunjunganId);
    if (!$summary) {
        return false;
    }

    if ($summary['total_tertutup'] >= $summary['total_tagihan']) {
        $pdo->prepare("UPDATE kunjungan SET status = 'selesai' WHERE kunjungan_id = ? AND status = 'menunggu_pembayaran'")
            ->execute([$kunjunganId]);
        return true;
    }

    return false;
}
