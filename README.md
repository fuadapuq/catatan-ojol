# CATATAN OJOL

**CATATAN OJOL** adalah aplikasi web *mobile-first* yang dirancang khusus untuk membantu driver ojek online (ojol) mencatat pemasukan dan pengeluaran harian secara cepat, memisahkan kas tunai vs saldo non-tunai, memantau target pendapatan harian, menganalisis performa keuangan lewat grafik interaktif, serta mengunduh laporan PDF siap cetak.

---

## Fitur Utama

- **Sistem Autentikasi & Keamanan**
  - Registrasi, login, dan logout berbasis PHP Session (`session_regenerate_id`, `password_hash`, `password_verify`), perlindungan CSRF token, PDO Prepared Statements, dan isolasi data per akun (`user_id`).
- **CRUD Transaksi Multi-Aplikasi & Kategori Ojol**
  - Pencatatan cepat dengan tab **Pemasukan** (*Gojek, Grab, Maxim, ShopeeFood, Tip/Lainnya*) dan **Pengeluaran** (*Bensin, Makan/Minum, Parkir, Kuota/Pulsa, Perawatan Motor, Lainnya*), lengkap dengan fitur edit dan hapus transaksi.
- **Pemisahan Kas Tunai vs Non-Tunai**
  - Otomatis menghitung **Kas Tunai Bersih** (uang cash di dompet) dan **Saldo Non-Tunai Bersih** (dompet aplikasi / QRIS) secara terpisah.
- **Target Pendapatan Harian**
  - Progress bar visual otomatis di halaman Beranda dengan indikator pencapaian persentase dan badge **Target Harian Tercapai!**, serta pengaturan nominal target fleksibel di halaman Profil.
- **Rekap 4 Periode**
  - Filter laporan **Harian**, **Mingguan** (rentang 7 hari), **Bulanan**, dan **Tahunan** yang seluruh rentang tanggalnya dihitung presisi dalam zona waktu WIB (`Asia/Jakarta`).
- **Dashboard Analitik Interaktif (Chart.js)**
  - **Bar Chart** perbandingan Pemasukan vs Pengeluaran menyesuaikan periode aktif, **Doughnut Chart** distribusi pengeluaran per kategori, serta **Kotak Insight Otomatis** yang menyorot pos pengeluaran terbesar.
- **Unduh Laporan PDF**
  - Ekspor laporan keuangan A4 portrait langsung dari browser menggunakan **jsPDF** & **jsPDF-AutoTable**, berisi info driver, periode, tabel ringkasan keuangan, dan tabel rincian transaksi.
- **Desain Mobile-First & Siap PWA**
  - Tampilan responsif nyaman digunakan satu jempol dengan navigasi bawah (*bottom navigation*) dan dukungan `manifest.json`.

---

## Tech Stack

- **Backend**: PHP Native terstruktur + PDO (MySQL)
- **Database**: MySQL / MariaDB (`utf8mb4`, InnoDB)
- **Frontend**: HTML5, Tailwind CSS (CDN), JavaScript Vanilla
- **Visualisasi & Ekspor**: Chart.js (CDN), jsPDF & jsPDF-AutoTable (CDN)
- **Tanpa Framework / Build Tools**: Tidak memerlukan Laravel, Composer, Node.js, maupun NPM.

---

## Struktur Folder

```text
catatan-ojol/
├── auth/
│   ├── cek_login.php          # Guard session & redirect otomatis lintas folder
│   ├── login.php              # Halaman masuk akun
│   ├── logout.php             # Handler hapus session
│   └── register.php           # Halaman pendaftaran driver baru
├── config/
│   └── koneksi.php            # Koneksi PDO, timezone Asia/Jakarta, helper rupiah() & e()
├── komponen/
│   ├── header.php             # HTML head, Tailwind CSS, Chart.js & container mobile
│   └── bottom_nav.php         # Navigasi bawah 4 menu dengan deteksi halaman aktif
├── proses/
│   ├── simpan_transaksi.php   # Validasi & INSERT transaksi baru
│   ├── update_transaksi.php   # Validasi kepemilikan & UPDATE transaksi
│   ├── hapus_transaksi.php    # Validasi kepemilikan & DELETE transaksi
│   └── update_profil.php      # Update nama, target harian & ganti password
├── index.php                  # Beranda (ringkasan hari ini, target, 5 transaksi terakhir)
├── catat.php                  # Form tambah pemasukan/pengeluaran
├── edit.php                   # Form edit & hapus transaksi
├── rekap.php                  # Rekap 4 periode, Chart.js, insight & unduh PDF
├── profil.php                 # Info akun, ubah target harian, ganti password & logout
├── database.sql               # Skema 3 tabel & seed kategori ojol
├── manifest.json              # Konfigurasi dasar PWA
└── README.md                  # Dokumentasi proyek
```

---

## Panduan Instalasi Lokal (Laragon)

1. **Siapkan Proyek**
   - Clone repositori ini atau salin folder proyek ke direktori web server Laragon:
     ```bash
     C:\laragon\www\catatan-ojol
     ```

2. **Jalankan Laragon**
   - Buka Laragon lalu klik **Start All** untuk mengaktifkan Apache/Nginx dan MySQL.

3. **Import Database**
   - Buka **HeidiSQL** (klik tombol *Database* di Laragon) atau **phpMyAdmin**.
   - Jalankan/import file `database.sql` dari root proyek. File ini akan otomatis membuat database `catatan_ojol`, 3 tabel (`users`, `categories`, `transactions`), beserta data awal kategori pemasukan & pengeluaran.

4. **Cek Konfigurasi Koneksi**
   - Buka file `config/koneksi.php` dan pastikan kredensial MySQL sesuai dengan Laragon lokal Anda (default Laragon):
     ```php
     $db_host = 'localhost';
     $db_name = 'catatan_ojol';
     $db_user = 'root';
     $db_pass = '';
     ```
   - *(Saat deploy ke hosting, cukup sesuaikan 4 variabel di atas dengan kredensial database hosting Anda.)*

5. **Buka Aplikasi di Browser**
   - Akses melalui browser:
     ```text
     http://localhost/catatan-ojol/
     ```
   - Daftar akun baru di halaman **Daftar**, lalu login untuk mulai mencatat keuangan harian.

---

## Link Aplikasi (Demo)

> **Live Demo**: _[Akan diisi setelah proses deployment ke hosting selesai]_
