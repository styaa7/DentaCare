USE dentacare;

-- Password semua akun demo: password123
INSERT INTO pengguna (pengguna_id, username, password_hash, peran) VALUES
(1, 'pasien1',      '$2y$10$GZeaMo4iV0Jkr38WWMlzYurvMqYo93ySdu4uz8TsNU6XUUWLFRcc6', 'pasien'),
(2, 'resepsionis1', '$2y$10$GZeaMo4iV0Jkr38WWMlzYurvMqYo93ySdu4uz8TsNU6XUUWLFRcc6', 'resepsionis'),
(3, 'dokter1',      '$2y$10$GZeaMo4iV0Jkr38WWMlzYurvMqYo93ySdu4uz8TsNU6XUUWLFRcc6', 'dokter'),
(4, 'dokter2',      '$2y$10$GZeaMo4iV0Jkr38WWMlzYurvMqYo93ySdu4uz8TsNU6XUUWLFRcc6', 'dokter'),
(5, 'kasir1',       '$2y$10$GZeaMo4iV0Jkr38WWMlzYurvMqYo93ySdu4uz8TsNU6XUUWLFRcc6', 'kasir'),
(6, 'manajer1',     '$2y$10$GZeaMo4iV0Jkr38WWMlzYurvMqYo93ySdu4uz8TsNU6XUUWLFRcc6', 'manajer'),
(7, 'penjamin1',    '$2y$10$GZeaMo4iV0Jkr38WWMlzYurvMqYo93ySdu4uz8TsNU6XUUWLFRcc6', 'penjamin');

INSERT INTO pasien (pasien_id, pengguna_id, no_rm, nik, nama, tanggal_lahir, telepon, alamat) VALUES
(1, 1,    'RM-20260101-001', '3404010101010001', 'Alya Putri',   '1999-05-14', '081234567890', 'Jl. Kaliurang KM 7, Sleman'),
(2, NULL, 'RM-20260101-002', '3404020202020002', 'Budi Santoso', '1995-11-20', '082198765432', 'Jl. Magelang KM 5, Yogyakarta');

INSERT INTO dokter (dokter_id, pengguna_id, no_str, nama, spesialisasi) VALUES
(1, 3, 'STR-DRG-0012026', 'drg. Nadia Kusuma',          'Konservasi Gigi'),
(2, 4, 'STR-DRG-0022026', 'drg. Hendra Wijaya, Sp.BM',  'Bedah Mulut');

INSERT INTO jadwal_praktik (dokter_id, hari, jam_mulai, jam_selesai) VALUES
(1, 'senin',  '09:00:00', '13:00:00'),
(1, 'selasa', '09:00:00', '13:00:00'),
(1, 'rabu',   '13:00:00', '17:00:00'),
(1, 'kamis',  '09:00:00', '13:00:00'),
(1, 'jumat',  '09:00:00', '13:00:00'),
(1, 'sabtu',  '09:00:00', '12:00:00'),
(2, 'senin',  '13:00:00', '17:00:00'),
(2, 'selasa', '13:00:00', '17:00:00'),
(2, 'rabu',   '09:00:00', '13:00:00'),
(2, 'kamis',  '13:00:00', '17:00:00'),
(2, 'jumat',  '13:00:00', '17:00:00'),
(2, 'sabtu',  '10:00:00', '14:00:00');

INSERT INTO tindakan (tindakan_id, nama_tindakan, tarif) VALUES
(1, 'Pemeriksaan & Konsultasi Gigi', 75000.00),
(2, 'Scaling & Pembersihan Karang Gigi', 250000.00),
(3, 'Penambalan Gigi Komposit', 300000.00),
(4, 'Pencabutan Gigi Sederhana', 275000.00),
(5, 'Perawatan Saluran Akar', 550000.00);

INSERT INTO obat (obat_id, nama_obat, satuan, harga, stok) VALUES
(1, 'Amoxicillin 500mg',         'tablet', 3500.00,  120),
(2, 'Asam Mefenamat 500mg',      'tablet', 2500.00,  150),
(3, 'Paracetamol 500mg',         'tablet', 1500.00,  200),
(4, 'Chlorhexidine Obat Kumur',  'botol',  45000.00, 40);

INSERT INTO asuransi (asuransi_id, nama_asuransi) VALUES
(1, 'BPJS Kesehatan'),
(2, 'Prudential Dental Care'),
(3, 'Allianz Care Indonesia');

INSERT INTO polis (polis_id, pasien_id, asuransi_id, nomor_polis) VALUES
(1, 1, 1, 'BPJS-000192837465'),
(2, 2, 2, 'PRU-9988776655');

INSERT INTO kunjungan (kunjungan_id, pasien_id, dokter_id, tanggal, jam, nomor_antrean, status) VALUES
(1, 1, 1, CURDATE(),                        '09:00:00', 1,    'menunggu'),
(2, 2, 1, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '10:00:00', NULL, 'terjadwal'),
(3, 1, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '13:00:00', NULL, 'terjadwal');
