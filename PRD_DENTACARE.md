# PRODUCT REQUIREMENTS DOCUMENT (PRD)
**DentaCare – Sistem Informasi Manajemen Klinik Gigi Berbasis Web**

* **Versi Dokumen:** 1.3 (Agent-Ready Specification)
* **Target Workspace:** Letakkan file ini di root folder proyek bersama file skema SQL (`01_skema.sql`).
* **Tim Pengembang:** Kelompok 5 – "Mamah, Mau Pindah Prodi" (Informatika FTI UII)

---

## 1. Instruksi Teknis Wajib (Tech Stack & Coding Standards)

*Coding agent* **WAJIB** mematuhi standar berikut secara konsisten di seluruh file:

1. **Bahasa & Runtime:** PHP 8.x Native (tanpa framework Laravel/CI), HTML5, CSS3, Vanilla JavaScript (ES6+).
2. **Database & Driver:** MySQL / MariaDB (`dentacare`) menggunakan **PDO** (`PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`). **Dilarang** mencampur dengan `mysqli`.
3. **UI Framework:** **Bootstrap 5.3 via CDN** + custom CSS minimal di `assets/css/style.css` dan `assets/css/print.css`.
4. **Keamanan:**
   * Password wajib memakai `password_hash($pw, PASSWORD_BCRYPT)` dan `password_verify()`.
   * Seluruh kueri SQL wajib memakai **PDO Prepared Statements** (`?` atau `:param`).
   * Seluruh output HTML wajib dibungkus fungsi helper `e($str)` (`htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8')`).
   * Kredensial database dibaca dari file `.env` melalui `config/database.php`.
5. **Skema Database:** Gunakan **16 tabel** persis seperti pada `01_skema.sql` (`pengguna`, `pasien`, `dokter`, `jadwal_praktik`, `kunjungan`, `pengingat`, `rekam_medis`, `tindakan`, `detail_tindakan`, `obat`, `resep`, `tagihan`, `pembayaran`, `asuransi`, `polis`, `klaim_asuransi`). Jangan mengubah nama tabel atau kolom utama.

---

## 2. Daftar Nilai Pasti (Exact String Constants)

Karena kolom status/peran pada skema bertipe `varchar`, seluruh kode PHP, HTML `<select>`, dan query SQL **WAJIB** menggunakan huruf kecil (*lowercase*) persis seperti daftar berikut:

* **`pengguna.peran` (6 Peran):** `'pasien'`, `'resepsionis'`, `'dokter'`, `'kasir'`, `'manajer'`, `'penjamin'`
* **`jadwal_praktik.hari`:** `'senin'`, `'selasa'`, `'rabu'`, `'kamis'`, `'jumat'`, `'sabtu'`, `'minggu'`
* **`kunjungan.status`:** `'terjadwal'`, `'menunggu'`, `'diperiksa'`, `'menunggu_pembayaran'`, `'selesai'`, `'dibatalkan'`, `'tidak_hadir'`
* **`pengingat.saluran`:** `'web'`, `'whatsapp'`, `'email'`
* **`pengingat.status_kirim`:** `'terkirim'`, `'gagal'`
* **`pembayaran.metode`:** `'tunai'`, `'transfer'`, `'debit'`
* **`klaim_asuransi.status_klaim`:** `'diajukan'`, `'diproses'`, `'disetujui'`, `'ditolak'`
* **Status Odontogram (JSON di `rekam_medis.catatan`):** `'sehat'`, `'karies'`, `'tambal'`, `'cabut'`, `'hilang'`

---

## 3. Konvensi Khusus Implementasi (Tanpa Ubah Skema ERD)

1. **Odontogram (`F04`):** Disimpan di `rekam_medis.catatan` dalam format JSON terstruktur:
   ```json
   {
     "odontogram": { "11": "sehat", "16": "karies", "36": "tambal" },
     "catatan_dokter": "Pasien disarankan kontrol 2 minggu lagi."
   }
   ```
   Antarmuka dokter (`dokter/periksa.php`) menampilkan grid interaktif **32 gigi notasi FDI** (18–11, 21–28, 48–41, 31–38) menggunakan Vanilla JS (`assets/js/odontogram.js`).
2. **Pengingat Jadwal (`F02`):**
   * **Otomatis di Web:** Dashboard Pasien (`pasien/dashboard.php`) otomatis menampilkan banner pengingat untuk `kunjungan` berstatus `'terjadwal'` pada hari ini atau besok (`H-1` / `Hari-H`).
   * **Trigger Manual Resepsionis:** Tombol **"Kirim Pengingat Besok"** pada `resepsionis/janji_temu.php` melakukan `INSERT` ke tabel `pengingat` (`waktu_kirim = NOW()`, `saluran = 'web'`, `status_kirim = 'terkirim'`) untuk seluruh jadwal besok yang belum memiliki log pengingat.
3. **Akses Peran Penjamin (`F07`):** Akun dengan `peran = 'penjamin'` dapat melihat seluruh daftar `klaim_asuransi` dengan fitur filter berdasarkan `asuransi.nama_asuransi`.

---

## 4. Matriks Hak Akses (RBAC – 6 Peran)

Keterangan: **C** = Create, **R** = Read, **U** = Update, **D** = Delete, **Own** = Hanya data milik sendiri.

| Modul / Fitur | `pasien` | `resepsionis` | `dokter` | `kasir` | `manajer` | `penjamin` |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Akun & Profil (`F01`)** | C (Reg), R/U (Own) | R (Pasien) | R (Own) | R (Own) | CRUD (Staf & User) | R (Own) |
| **Master (`jadwal_praktik`, `tindakan`, `obat`, `asuransi`)** | R (Jadwal) | R | R | R | CRUD | R (Asuransi) |
| **Janji Temu & Pengingat (`F02`)** | C, R/U (Own) | CRUD + Trigger | R (Own) | - | R | - |
| **Antrean Pasien (`F03`)** | R (Own) | C, R, U | R, U (Status) | R | R | - |
| **Rekam Medis, Tindakan & Resep (`F04`)** | R (Own) | - | C, R, U | R (Tindakan) | - | R (Ringkasan) |
| **Kasir & Pembayaran (`F06`)** | R (Own) | - | - | C, R, U | R | R (Tagihan) |
| **Polis & Klaim Asuransi (`F07`)** | R (Own) | C, R (Polis) | - | C, R (Klaim) | R | R, U (Status) |

---

## 5. Spesifikasi Fungsional & Aturan Bisnis (6 Modul MVP)

### `F01` – Manajemen Akun & Hak Akses (RBAC)
* **Registrasi Pasien (`register.php`):** Transaksi PDO memasukkan data ke `pengguna` (`peran = 'pasien'`) dan `pasien` (`no_rm` auto-generate format `RM-YYYYMMDD-XXX`, `nik` 16 digit unik).
* **Login (`login.php`):** Simpan `$_SESSION['pengguna_id']`, `$_SESSION['username']`, `$_SESSION['peran']`, serta `$_SESSION['pasien_id']` atau `$_SESSION['dokter_id']` (jika relevan). Arahkan otomatis ke dashboard peran masing-masing.
* **Proteksi Halaman (`middleware/auth.php`):** Sediakan fungsi `require_role(array $allowed_roles)` yang wajib dipanggil di baris paling atas setiap halaman internal.

### `F02` – Pemesanan & Pengingat Jadwal
* **Booking (`pasien/booking.php`):** Pasien memilih `dokter_id`, `tanggal`, dan `jam` sesuai `jadwal_praktik` aktif (gunakan endpoint `api/slot_dokter.php`). Simpan ke `kunjungan` dengan `status = 'terjadwal'` dan `nomor_antrean = NULL`.
* **Anti *Double-Booking*:** Tolak pesanan jika sudah ada baris di `kunjungan` dengan `dokter_id`, `tanggal`, dan `jam` yang sama dan `status != 'dibatalkan'`.
* **Pembatalan:** Pasien/Resepsionis hanya boleh mengubah `status` menjadi `'dibatalkan'` jika status saat ini masih `'terjadwal'`.

### `F03` – Antrean Pasien
* **Check-in (`resepsionis/antrean.php`):** Resepsionis klik *Check-in* pada kunjungan `'terjadwal'` (atau input pasien *walk-in*). Generate `nomor_antrean = COALESCE(MAX(nomor_antrean), 0) + 1` untuk `tanggal` hari itu, lalu ubah `status = 'menunggu'`.
* **Tracking *No-Show*:** Resepsionis dapat menandai kunjungan `'terjadwal'` yang tidak datang menjadi `status = 'tidak_hadir'`.
* **Alur Status:** `'terjadwal'` $\rightarrow$ `'menunggu'` $\rightarrow$ `'diperiksa'` $\rightarrow$ `'menunggu_pembayaran'` $\rightarrow$ `'selesai'`.

### `F04` – Rekam Medis Elektronik (EMR & Odontogram)
* **Pencarian Cepat ($\le 10$ detik):** Halaman `dokter/cari_pasien.php` memanggil `api/cari_pasien.php?q=...` via `fetch()` (AJAX) berdasarkan `no_rm`, `nik`, atau `nama`.
* **Pemeriksaan (`dokter/periksa.php`):** Dokter memanggil pasien (`status = 'diperiksa'`), mengisi:
  1. `rekam_medis` (`keluhan`, `diagnosis`, `catatan` berisi JSON odontogram + catatan dokter).
  2. `detail_tindakan` (pilih `tindakan_id`, `jumlah`, salin `tindakan.tarif` ke `harga_satuan`).
  3. `resep` (pilih `obat_id`, `jumlah`, `aturan_pakai`).
* **Transaksi Atomik:** Simpan ketiganya dalam `PDO::beginTransaction()`, lalu ubah `kunjungan.status = 'menunggu_pembayaran'`. Riwayat `rekam_medis` sebelumnya ditampilkan *read-only*.

### `F06` – Kasir & Penagihan
* **Perhitungan Otomatis (`kasir/tagihan.php` & `kasir/bayar.php`):**
  $$\text{Total Tagihan} = \sum (\text{detail\_tindakan.jumlah} \times \text{detail\_tindakan.harga\_satuan}) + \sum (\text{resep.jumlah} \times \text{obat.harga})$$
* **Penerbitan Tagihan:** Satu `kunjungan_id` hanya memiliki maksimal satu baris di `tagihan`.
* **Pembayaran & Cetak:** Catat di `pembayaran`. Jika total `pembayaran.jumlah_bayar` + `klaim_asuransi.jumlah_klaim` (yang berstatus `'disetujui'`) $\ge$ Total Tagihan, ubah `kunjungan.status = 'selesai'`. Sediakan `kasir/struk.php` dengan CSS `@media print`.

### `F07` – Klaim Asuransi / Penjamin
* **Data Polis (`resepsionis/polis.php`):** CRUD kepemilikan polis pasien (`polis`).
* **Pengajuan Klaim (`kasir/klaim.php`):** Kasir memilih `tagihan_id` dan `polis_id` milik pasien, mengisi `jumlah_klaim`, lalu simpan ke `klaim_asuransi` (`status_klaim = 'diajukan'`, `tanggal_ajuan = CURDATE()`).
* **Verifikasi Penjamin (`penjamin/klaim.php`):** Penjamin melihat rincian tindakan/tagihan dan mengubah `status_klaim` (`'diajukan'` $\rightarrow$ `'diproses'` $\rightarrow$ `'disetujui'` / `'ditolak'`).
* **Aturan Penolakan/Persetujuan:**
  * Jika `'disetujui'` dan menutup seluruh tagihan $\rightarrow$ `kunjungan.status = 'selesai'`.
  * Jika `'ditolak'` $\rightarrow$ tagihan otomatis tetap muncul sebagai belum lunas di `kasir/tagihan.php` untuk ditagihkan ke pasien.

---

## 6. Struktur Folder Proyek

```text
dentacare/
├── .env                    # DB_HOST, DB_NAME, DB_USER, DB_PASS
├── .htaccess               # Deny akses ke .env
├── 01_skema.sql            # Skema 16 tabel ERD
├── seed.sql                # Akun demo 6 peran + data master contoh
├── PRD.md                  # Dokumen ini
├── config/
│   └── database.php        # Koneksi PDO + helper e() & redirect()
├── middleware/
│   └── auth.php            # session_start() & require_role()
├── includes/
│   ├── header.php          # Bootstrap 5 CDN + Navbar dinamis per peran
│   └── footer.php          # Bootstrap JS CDN
├── assets/
│   ├── css/
│   │   ├── style.css
│   │   └── print.css
│   └── js/
│       ├── odontogram.js
│       └── search_pasien.js
├── api/
│   ├── cari_pasien.php
│   └── slot_dokter.php
├── pasien/                 # dashboard.php, booking.php, riwayat.php
├── resepsionis/            # antrean.php, janji_temu.php, polis.php
├── dokter/                 # antrean.php, cari_pasien.php, periksa.php
├── kasir/                  # tagihan.php, bayar.php, struk.php, klaim.php
├── penjamin/               # klaim.php
├── manajer/                # dashboard.php, pengguna.php, master_jadwal.php, master_tindakan.php, master_obat.php, master_asuransi.php
├── index.php
├── login.php
├── register.php
└── logout.php
```

---

## 7. Rencana Pengerjaan Bertahap (Agent Execution Plan)

Kerjakan proyek ini dalam **4 tahap berurutan** dan verifikasi tiap tahap sebelum lanjut:

1. **Tahap 1 – Fondasi & `F01`:** Buat `.env`, `.htaccess`, `config/database.php`, `middleware/auth.php`, `includes/header.php`, `includes/footer.php`, `seed.sql` (6 akun demo dengan password `password123` + master data awal), `index.php`, `login.php`, `register.php`, dan `logout.php`.
2. **Tahap 2 – Master Data Manajer & `F02`:** Buat seluruh halaman CRUD di folder `manajer/`, `api/slot_dokter.php`, `pasien/dashboard.php`, `pasien/booking.php`, `pasien/riwayat.php`, dan `resepsionis/janji_temu.php` (+ tombol kirim pengingat).
3. **Tahap 3 – Antrean `F03` & EMR `F04`:** Buat `resepsionis/antrean.php`, `api/cari_pasien.php`, `assets/js/search_pasien.js`, `assets/js/odontogram.js`, `dokter/antrean.php`, `dokter/cari_pasien.php`, dan `dokter/periksa.php`.
4. **Tahap 4 – Kasir `F06` & Klaim `F07`:** Buat `resepsionis/polis.php`, `kasir/tagihan.php`, `kasir/bayar.php`, `kasir/struk.php`, `kasir/klaim.php`, `penjamin/klaim.php`, serta `manajer/dashboard.php` (ringkasan antrean & persentase *no-show*).