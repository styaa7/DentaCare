# DentaCare – Sistem Informasi Manajemen Klinik Gigi Berbasis Web

Dikembangkan oleh **Kelompok 5 – Informatika FTI UII** untuk mata kuliah Pengembangan Aplikasi Berbasis Web (PABW) dan siap di-deploy pada infrastruktur kontainer (Docker + Nagios) untuk Sistem dan Jaringan Komputer (SJK).

## Tech Stack
* **Backend:** PHP 8.x Native (PDO Prepared Statements, `password_hash` BCRYPT, CSRF token, output escaping `e()`)
* **Database:** MySQL / MariaDB (`dentacare`, 16 tabel pada `01_skema.sql`)
* **Frontend:** Bootstrap 5.3 (CDN), Vanilla JS (ES6+), CSS3 (`assets/css/style.css`, `assets/css/print.css`)

## Cara Menjalankan (Lokal / XAMPP / PHP Server)
1. **Impor Database:**
   Jalankan `01_skema.sql` lalu `seed.sql` pada MySQL/MariaDB Anda:
   ```sql
   SOURCE 01_skema.sql;
   SOURCE seed.sql;
   ```
2. **Konfigurasi Environment:**
   Salin `.env.example` menjadi `.env` (file `.env` sudah di-ignore oleh `.gitignore` agar kredensial tidak masuk ke repositori Git):
   ```env
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=dentacare
   DB_USER=root
   DB_PASS=
   ```
   > Pada lingkungan Docker, `config/database.php` otomatis memprioritaskan *environment variable* container (`getenv()`) dan menggunakan `.env` sebagai fallback.
3. **Jalankan Web Server:**
   Akses folder proyek melalui Apache (XAMPP/Docker) atau jalankan PHP built-in server:
   ```bash
   php -S localhost:8000
   ```
   Lalu buka `http://localhost:8000` di browser.

## Akun Demo (`seed.sql`)
Seluruh akun demo menggunakan password: `password123`

| Peran | Username | Halaman Utama |
| :--- | :--- | :--- |
| `pasien` | `pasien1` | `pasien/dashboard.php` |
| `resepsionis` | `resepsionis1` | `resepsionis/antrean.php` |
| `dokter` | `dokter1` / `dokter2` | `dokter/antrean.php` |
| `kasir` | `kasir1` | `kasir/tagihan.php` |
| `manajer` | `manajer1` | `manajer/dashboard.php` |
| `penjamin` | `penjamin1` | `penjamin/klaim.php` |
