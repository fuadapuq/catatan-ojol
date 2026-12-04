<?php
require_once __DIR__ . '/auth/cek_login.php';
require_role(['driver', 'pasangan']);

$isPasangan   = (($_SESSION['user_role'] ?? '') === 'pasangan');
$targetUserId = get_effective_driver_id();
$userNama     = (string) ($_SESSION['user_nama'] ?? 'Driver');
$hariIni      = date('Y-m-d');

// Generate CSRF token jika belum ada (untuk form ringkas Log On-Bid driver)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Format tanggal Indonesia rapi (tanpa bergantung pada locale server)
$daftarHari = [
    'Sunday'    => 'Minggu',
    'Monday'    => 'Senin',
    'Tuesday'   => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday'  => 'Kamis',
    'Friday'    => 'Jumat',
    'Saturday'  => 'Sabtu',
];
$daftarBulan = [
    1  => 'Januari',
    2  => 'Februari',
    3  => 'Maret',
    4  => 'April',
    5  => 'Mei',
    6  => 'Juni',
    7  => 'Juli',
    8  => 'Agustus',
    9  => 'September',
    10 => 'Oktober',
    11 => 'November',
    12 => 'Desember',
];
$hariLabel        = $daftarHari[date('l')] ?? '';
$bulanLabel       = $daftarBulan[(int) date('n')] ?? '';
$tanggalIndonesia = trim($hariLabel . ', ' . date('j') . ' ' . $bulanLabel . ' ' . date('Y'));

// Sapaan berdasarkan jam WIB
$jamSekarang = (int) date('G');
if ($jamSekarang >= 4 && $jamSekarang < 11) {
    $sapaan = 'Selamat pagi';
} elseif ($jamSekarang >= 11 && $jamSekarang < 15) {
    $sapaan = 'Selamat siang';
} elseif ($jamSekarang >= 15 && $jamSekarang < 18) {
    $sapaan = 'Selamat sore';
} else {
    $sapaan = 'Selamat malam';
}

// Ambil dan hapus flash message jika ada
$flashSuccess = '';
if (!empty($_SESSION['flash_success'])) {
    $flashSuccess = (string) $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

$flashError = '';
if (!empty($_SESSION['flash_error'])) {
    $flashError = (string) $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// 1. Cek tautan driver (untuk mode pasangan) & ambil target_harian terbaru
$belumTertaut       = false;
$namaDriverDipantau = '';
$targetHarian       = 150000;

if ($isPasangan) {
    if ($targetUserId > 0) {
        $stmtDriver = $pdo->prepare(
            "SELECT id, nama, target_harian FROM users WHERE id = :id AND role = 'driver' LIMIT 1"
        );
        $stmtDriver->execute([':id' => $targetUserId]);
        $driverRow = $stmtDriver->fetch();

        if ($driverRow) {
            $namaDriverDipantau = (string) $driverRow['nama'];
            $targetHarian       = (int) ($driverRow['target_harian'] ?? 150000);
        } else {
            $belumTertaut = true;
        }
    } else {
        $belumTertaut = true;
    }
} else {
    $stmtUser = $pdo->prepare('SELECT nama, target_harian FROM users WHERE id = :user_id LIMIT 1');
    $stmtUser->execute([':user_id' => $targetUserId]);
    $userRow = $stmtUser->fetch();

    if ($userRow) {
        $userNama              = (string) $userRow['nama'];
        $_SESSION['user_nama'] = $userNama;
        $targetHarian          = (int) ($userRow['target_harian'] ?? 150000);
    }
}

$totalPemasukan      = 0;
$totalPengeluaran    = 0;
$pendapatanBersih    = 0;
$kasTunaiBersih      = 0;
$saldoNonTunaiBersih = 0;
$targetTercapai      = false;
$persenBar           = 0.0;
$persenTampil        = 0;
$transaksiHariIni    = [];
$adaWorkLogHariIni   = false;
$jamOnbidHariIni     = 0.0;
$jumlahOrderHariIni  = 0;
$bersihPerJamHariIni = null;

$formatJamId = function (float $jam): string {
    $str = number_format($jam, 1, ',', '.');
    $str = rtrim($str, '0');
    $str = rtrim($str, ',');
    return $str . ' jam';
};

if (!$belumTertaut) {
    // 2. Hitung ringkasan keuangan hari ini dengan COALESCE(SUM(...), 0)
    $stmtRingkasan = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN c.jenis = 'pemasukan' THEN t.nominal ELSE 0 END), 0) AS total_pemasukan,
            COALESCE(SUM(CASE WHEN c.jenis = 'pengeluaran' THEN t.nominal ELSE 0 END), 0) AS total_pengeluaran,
            COALESCE(SUM(CASE WHEN c.jenis = 'pemasukan' AND t.metode_pembayaran = 'tunai' THEN t.nominal ELSE 0 END), 0) AS pemasukan_tunai,
            COALESCE(SUM(CASE WHEN c.jenis = 'pengeluaran' AND t.metode_pembayaran = 'tunai' THEN t.nominal ELSE 0 END), 0) AS pengeluaran_tunai,
            COALESCE(SUM(CASE WHEN c.jenis = 'pemasukan' AND t.metode_pembayaran = 'non_tunai' THEN t.nominal ELSE 0 END), 0) AS pemasukan_non_tunai,
            COALESCE(SUM(CASE WHEN c.jenis = 'pengeluaran' AND t.metode_pembayaran = 'non_tunai' THEN t.nominal ELSE 0 END), 0) AS pengeluaran_non_tunai
         FROM transactions t
         INNER JOIN categories c ON t.category_id = c.id
         WHERE t.user_id = :user_id
           AND t.tanggal = :tanggal"
    );
    $stmtRingkasan->execute([
        ':user_id' => $targetUserId,
        ':tanggal' => $hariIni,
    ]);
    $ringkasan = $stmtRingkasan->fetch();

    $totalPemasukan      = (int) ($ringkasan['total_pemasukan'] ?? 0);
    $totalPengeluaran    = (int) ($ringkasan['total_pengeluaran'] ?? 0);
    $pendapatanBersih    = $totalPemasukan - $totalPengeluaran;
    $pemasukanTunai      = (int) ($ringkasan['pemasukan_tunai'] ?? 0);
    $pengeluaranTunai    = (int) ($ringkasan['pengeluaran_tunai'] ?? 0);
    $kasTunaiBersih      = $pemasukanTunai - $pengeluaranTunai;
    $pemasukanNonTunai   = (int) ($ringkasan['pemasukan_non_tunai'] ?? 0);
    $pengeluaranNonTunai = (int) ($ringkasan['pengeluaran_non_tunai'] ?? 0);
    $saldoNonTunaiBersih = $pemasukanNonTunai - $pengeluaranNonTunai;

    // 3. Hitung progres target harian (aman dari division by zero & nilai negatif)
    if ($targetHarian > 0) {
        $persenAsli = ($pendapatanBersih / $targetHarian) * 100;
        $persenBar  = max(0.0, min(100.0, round($persenAsli, 1)));

        if ($pendapatanBersih >= $targetHarian) {
            $targetTercapai = true;
            $persenTampil   = (int) round($persenAsli);
        } elseif ($pendapatanBersih > 0) {
            $persenTampil = min(99, (int) floor($persenAsli));
        } else {
            $persenTampil = 0;
        }
    }

    // 4. Ambil 5 transaksi terakhir hari ini
    $stmtTransaksi = $pdo->prepare(
        'SELECT
            t.id,
            t.metode_pembayaran,
            t.nominal,
            t.catatan,
            t.created_at,
            c.nama_kategori,
            c.jenis
         FROM transactions t
         INNER JOIN categories c ON t.category_id = c.id
         WHERE t.user_id = :user_id
           AND t.tanggal = :tanggal
         ORDER BY t.id DESC
         LIMIT 5'
    );
    $stmtTransaksi->execute([
        ':user_id' => $targetUserId,
        ':tanggal' => $hariIni,
    ]);
    $transaksiHariIni = $stmtTransaksi->fetchAll();

    // 5. Ambil log jam on-bid hari ini (aman meski tabel belum dimigrasi)
    try {
        $stmtWorkLog = $pdo->prepare(
            'SELECT jam_onbid, jumlah_order
             FROM work_logs
             WHERE user_id = :user_id AND tanggal = :tanggal
             LIMIT 1'
        );
        $stmtWorkLog->execute([
            ':user_id' => $targetUserId,
            ':tanggal' => $hariIni,
        ]);
        $workLogRow = $stmtWorkLog->fetch();

        if ($workLogRow) {
            $adaWorkLogHariIni   = true;
            $jamOnbidHariIni     = (float) $workLogRow['jam_onbid'];
            $jumlahOrderHariIni  = (int) $workLogRow['jumlah_order'];
            if ($jamOnbidHariIni > 0) {
                $bersihPerJamHariIni = (int) round($pendapatanBersih / $jamOnbidHariIni);
            }
        }
    } catch (PDOException $ex) {
        $adaWorkLogHariIni = false;
    }
}

// Inisial avatar
$inisialNama = strtoupper(substr(trim($userNama), 0, 1));
if ($inisialNama === '') {
    $inisialNama = 'D';
}

$page_title = 'Beranda';
require_once __DIR__ . '/komponen/header.php';
?>

<!-- Header Sapaan -->
<header class="bg-gradient-to-br from-green-600 to-emerald-700 text-white px-5 pt-6 pb-16 rounded-b-3xl">
    <div class="flex items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="text-xs font-medium text-green-100"><?= e($sapaan) ?>,</p>
            <h1 class="text-xl font-bold tracking-tight truncate"><?= e($userNama) ?></h1>
            <p class="text-xs text-green-100/90 mt-1 flex items-center gap-1.5">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <span><?= e($tanggalIndonesia) ?></span>
            </p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <button
                type="button"
                data-theme-toggle
                onclick="window.toggleCatatanOjolTheme()"
                aria-label="Ubah tema terang atau gelap"
                title="Beralih ke Mode Gelap"
                class="w-10 h-10 rounded-full bg-white/20 border border-white/30 flex items-center justify-center text-white hover:bg-white/30 transition shrink-0"
            >
                <svg data-icon-moon xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                </svg>
                <svg data-icon-sun xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                </svg>
            </button>
            <a href="profil.php" aria-label="Buka halaman profil" class="w-10 h-10 rounded-full bg-white/20 border border-white/30 flex items-center justify-center text-base font-bold text-white shrink-0 hover:bg-white/30 transition">
                <?= e($inisialNama) ?>
            </a>
        </div>
    </div>
</header>

<main class="px-4 -mt-11 space-y-4">
    <!-- Flash Messages -->
    <?php if ($flashSuccess !== ''): ?>
        <div class="rounded-xl bg-green-50 border border-green-200 p-3.5 text-sm text-green-800 flex items-start gap-2.5 shadow-sm" role="status">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-green-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><?= e($flashSuccess) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($flashError !== ''): ?>
        <div class="rounded-xl bg-red-50 border border-red-200 p-3.5 text-sm text-red-700 flex items-start gap-2.5 shadow-sm" role="alert">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><?= e($flashError) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($isPasangan && $belumTertaut): ?>
        <!-- Kartu Informasi Belum Tertaut ke Driver -->
        <section class="bg-white rounded-2xl shadow-md border border-amber-200 p-6 text-center">
            <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-amber-50 text-amber-600 mb-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />
                </svg>
            </div>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 mb-2">
                Mode Pantau (Read-Only)
            </span>
            <h2 class="text-base font-bold text-gray-900">Akun Belum Tertaut ke Driver</h2>
            <p class="text-xs text-gray-600 mt-1.5 leading-relaxed">
                Akun Anda saat ini belum atau tidak lagi tertaut ke akun Driver Ojol. Silakan masukkan <strong>Kode Tautan Driver</strong> di halaman Profil untuk mulai memantau penghasilan.
            </p>
            <a href="profil.php" class="inline-flex items-center justify-center gap-1.5 mt-4 px-5 py-3 rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white text-sm font-semibold shadow-sm transition">
                <span>Hubungkan di Halaman Profil</span>
            </a>
        </section>
    <?php else: ?>
        <?php if ($isPasangan): ?>
            <!-- Banner Mode Pantau (Read-Only) -->
            <section class="rounded-2xl bg-indigo-50 border border-indigo-200 p-3.5 shadow-sm flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </span>
                <div class="min-w-0">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-800">
                        Mode Pantau (Read-Only)
                    </span>
                    <p class="text-xs text-indigo-900 mt-1">
                        Memantau penghasilan: <strong class="font-bold"><?= e($namaDriverDipantau) ?></strong>
                    </p>
                </div>
            </section>
        <?php endif; ?>

        <!-- Kartu Utama: Pendapatan Bersih Hari Ini -->
    <section class="bg-white rounded-2xl shadow-md border border-gray-100 p-5">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Pendapatan Bersih Hari Ini</span>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-green-50 text-green-700 border border-green-100">
                Hari Ini
            </span>
        </div>
        <p class="text-3xl font-extrabold tracking-tight mt-2 <?= $pendapatanBersih < 0 ? 'text-red-600' : 'text-gray-900' ?>">
            <?= e(rupiah($pendapatanBersih)) ?>
        </p>

        <!-- Ringkasan Total Masuk & Total Keluar -->
        <div class="grid grid-cols-2 gap-3 mt-4 pt-4 border-t border-gray-100">
            <div class="rounded-xl bg-green-50/70 border border-green-100 p-3">
                <div class="flex items-center gap-1.5 text-xs font-medium text-green-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 4.5l-15 15m0 0h11.25m-11.25 0V8.25" />
                    </svg>
                    <span>Total Masuk</span>
                </div>
                <p class="text-base font-bold text-green-700 mt-1 truncate"><?= e(rupiah($totalPemasukan)) ?></p>
            </div>

            <div class="rounded-xl bg-red-50/70 border border-red-100 p-3">
                <div class="flex items-center gap-1.5 text-xs font-medium text-red-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                    </svg>
                    <span>Total Keluar</span>
                </div>
                <p class="text-base font-bold text-red-600 mt-1 truncate"><?= e(rupiah($totalPengeluaran)) ?></p>
            </div>
        </div>
    </section>

    <!-- 2 Kotak Pemisah: Tunai vs Non-Tunai -->
    <section class="grid grid-cols-2 gap-3">
        <!-- Kas Tunai Bersih -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4">
            <div class="flex items-center gap-2 mb-2">
                <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                    </svg>
                </span>
                <span class="text-xs font-semibold text-gray-600 leading-tight">Kas Tunai<br>Bersih</span>
            </div>
            <p class="text-base font-bold truncate <?= $kasTunaiBersih < 0 ? 'text-red-600' : 'text-gray-900' ?>">
                <?= e(rupiah($kasTunaiBersih)) ?>
            </p>
            <p class="text-[11px] text-gray-400 mt-1 truncate">
                Uang cash di dompet
            </p>
        </div>

        <!-- Saldo Non-Tunai Bersih -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4">
            <div class="flex items-center gap-2 mb-2">
                <span class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                    </svg>
                </span>
                <span class="text-xs font-semibold text-gray-600 leading-tight">Saldo Non-Tunai<br>Bersih</span>
            </div>
            <p class="text-base font-bold truncate <?= $saldoNonTunaiBersih < 0 ? 'text-red-600' : 'text-gray-900' ?>">
                <?= e(rupiah($saldoNonTunaiBersih)) ?>
            </p>
            <p class="text-[11px] text-gray-400 mt-1 truncate">
                Dompet aplikasi / QRIS
            </p>
        </div>
    </section>

    <!-- Kartu Progress Target Harian -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4">
        <div class="flex items-center justify-between gap-2 mb-2.5">
            <h2 class="text-sm font-bold text-gray-900">Progress Target Harian</h2>
            <?php if ($targetHarian > 0 && $targetTercapai): ?>
                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    Target Harian Tercapai!
                </span>
            <?php elseif ($targetHarian > 0): ?>
                <span class="text-xs font-bold text-green-700 bg-green-50 px-2.5 py-0.5 rounded-full">
                    <?= e((string) $persenTampil) ?>%
                </span>
            <?php elseif (!$isPasangan): ?>
                <a href="profil.php" class="text-xs font-semibold text-green-600 hover:underline">Atur Target</a>
            <?php endif; ?>
        </div>

        <?php if ($targetHarian > 0): ?>
            <div class="w-full bg-gray-100 rounded-full h-3 overflow-hidden" role="progressbar" aria-valuenow="<?= e((string) $persenBar) ?>" aria-valuemin="0" aria-valuemax="100">
                <div class="bg-green-600 h-3 rounded-full transition-all duration-300" style="width: <?= e((string) $persenBar) ?>%"></div>
            </div>
            <p class="text-xs text-gray-600 mt-2.5">
                Tercapai <span class="font-semibold text-gray-900"><?= e(rupiah($pendapatanBersih)) ?></span>
                dari <span class="font-semibold text-gray-900"><?= e(rupiah($targetHarian)) ?></span>
                (<span class="font-semibold text-green-700"><?= e((string) $persenTampil) ?>%</span>)
            </p>
        <?php else: ?>
            <div class="w-full bg-gray-100 rounded-full h-3 overflow-hidden">
                <div class="bg-gray-300 h-3 rounded-full" style="width: 0%"></div>
            </div>
            <p class="text-xs text-gray-500 mt-2.5">
                <?php if ($isPasangan): ?>
                    Target harian driver belum diatur (Rp 0).
                <?php else: ?>
                    Target harian belum diatur (Rp 0). Silakan atur target di halaman <a href="profil.php" class="font-semibold text-green-600 hover:underline">Profil</a>.
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </section>

    <!-- Kartu Ringkas: Log On-Bid Hari Ini -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <span class="w-7 h-7 rounded-lg bg-emerald-50 text-green-600 flex items-center justify-center shrink-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </span>
                <h2 class="text-sm font-bold text-gray-900">Log On-Bid Hari Ini</h2>
            </div>
            <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full <?= $adaWorkLogHariIni ? 'bg-green-50 text-green-700 border border-green-100' : 'bg-gray-100 text-gray-500' ?>">
                <?= $adaWorkLogHariIni ? 'Tercatat' : 'Belum diisi' ?>
            </span>
        </div>

        <!-- Ringkasan 3 Metrik On-Bid -->
        <div class="grid grid-cols-3 gap-2">
            <div class="rounded-xl bg-gray-50 border border-gray-100 p-2.5 text-center">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Jam On-Bid</p>
                <p class="text-xs font-bold text-gray-900 mt-1 truncate">
                    <?= $jamOnbidHariIni > 0 ? e($formatJamId($jamOnbidHariIni)) : '-' ?>
                </p>
            </div>
            <div class="rounded-xl bg-gray-50 border border-gray-100 p-2.5 text-center">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-500">Order</p>
                <p class="text-xs font-bold text-gray-900 mt-1 truncate">
                    <?= $adaWorkLogHariIni ? e((string) $jumlahOrderHariIni . ' order') : '-' ?>
                </p>
            </div>
            <div class="rounded-xl bg-emerald-50/70 border border-emerald-100 p-2.5 text-center">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-emerald-700">Bersih / Jam</p>
                <p class="text-xs font-bold mt-1 truncate <?= ($bersihPerJamHariIni !== null && $bersihPerJamHariIni < 0) ? 'text-red-600' : 'text-emerald-800' ?>">
                    <?= $bersihPerJamHariIni !== null ? e(rupiah($bersihPerJamHariIni)) : '-' ?>
                </p>
            </div>
        </div>

        <?php if (!$isPasangan): ?>
            <!-- Form Ringkas Update Log On-Bid (Khusus Driver) -->
            <form method="POST" action="proses/simpan_worklog.php" class="pt-2 border-t border-gray-100 space-y-2.5">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="tanggal" value="<?= e($hariIni) ?>">

                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label for="jam_onbid" class="block text-[11px] font-semibold text-gray-600 mb-1">Jam On-Bid</label>
                        <input
                            type="text"
                            id="jam_onbid"
                            name="jam_onbid"
                            inputmode="decimal"
                            required
                            value="<?= $adaWorkLogHariIni ? e(rtrim(rtrim(number_format($jamOnbidHariIni, 1, '.', ''), '0'), '.')) : '' ?>"
                            placeholder="Contoh: 6.5"
                            class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                        >
                    </div>
                    <div>
                        <label for="jumlah_order" class="block text-[11px] font-semibold text-gray-600 mb-1">Jumlah Order</label>
                        <input
                            type="number"
                            id="jumlah_order"
                            name="jumlah_order"
                            min="0"
                            max="200"
                            step="1"
                            inputmode="numeric"
                            required
                            value="<?= $adaWorkLogHariIni ? e((string) $jumlahOrderHariIni) : '' ?>"
                            placeholder="Contoh: 12"
                            class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                        >
                    </div>
                </div>

                <button
                    type="submit"
                    class="w-full rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white text-xs font-bold py-2.5 px-4 shadow-sm transition"
                >
                    <?= $adaWorkLogHariIni ? 'Perbarui Log' : 'Simpan Log' ?>
                </button>
            </form>
        <?php endif; ?>
    </section>

    <!-- 5 Transaksi Terakhir Hari Ini -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-bold text-gray-900">5 Transaksi Terakhir Hari Ini</h2>
            <a href="rekap.php" class="text-xs font-semibold text-green-600 hover:text-green-700">Lihat Rekap &rarr;</a>
        </div>

        <?php if (empty($transaksiHariIni)): ?>
            <div class="text-center py-6 px-3">
                <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-green-50 text-green-600 mb-3">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z" />
                    </svg>
                </div>
                <p class="text-sm font-semibold text-gray-800">Belum ada transaksi hari ini</p>
                <?php if ($isPasangan): ?>
                    <p class="text-xs text-gray-500 mt-1">Driver belum mencatat pemasukan atau pengeluaran hari ini.</p>
                <?php else: ?>
                    <p class="text-xs text-gray-500 mt-1">Yuk catat orderan masuk atau bensin hari ini agar keuangan selalu terpantau.</p>
                    <a href="catat.php" class="inline-flex items-center justify-center gap-1.5 mt-4 px-5 py-3 rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white text-sm font-semibold shadow-sm transition">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span>Catat Transaksi</span>
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($transaksiHariIni as $trx): ?>
                    <?php
                    $isPemasukan = ($trx['jenis'] === 'pemasukan');
                    $isTunai     = ($trx['metode_pembayaran'] === 'tunai');
                    $waktuTrx    = !empty($trx['created_at']) ? date('H:i', strtotime($trx['created_at'])) : '';
                    $catatanTrx  = trim((string) ($trx['catatan'] ?? ''));
                    ?>
                    <li class="py-1 first:pt-0 last:pb-0">
                        <?php if ($isPasangan): ?>
                            <div class="py-2.5 flex items-center justify-between gap-3">
                        <?php else: ?>
                            <a href="edit.php?id=<?= e((string) $trx['id']) ?>" class="py-2.5 px-2 -mx-2 rounded-xl hover:bg-gray-50 active:bg-gray-100 flex items-center justify-between gap-3 transition group">
                        <?php endif; ?>
                                <div class="flex items-start gap-3 min-w-0">
                                    <span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 mt-0.5 <?= $isPemasukan ? 'bg-green-50 text-green-600' : 'bg-red-50 text-red-500' ?>">
                                        <?php if ($isPemasukan): ?>
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 4.5l-15 15m0 0h11.25m-11.25 0V8.25" />
                                            </svg>
                                        <?php else: ?>
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                                            </svg>
                                        <?php endif; ?>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="flex items-center flex-wrap gap-1.5">
                                            <p class="text-sm font-semibold text-gray-900 truncate"><?= e($trx['nama_kategori']) ?></p>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold <?= $isTunai ? 'bg-amber-50 text-amber-700 border border-amber-200/70' : 'bg-blue-50 text-blue-700 border border-blue-200/70' ?>">
                                                <?= $isTunai ? 'Tunai' : 'Non-Tunai' ?>
                                            </span>
                                        </div>
                                        <p class="text-xs text-gray-500 truncate mt-0.5">
                                            <?php if ($catatanTrx !== ''): ?>
                                                <?= e($catatanTrx) ?>
                                            <?php else: ?>
                                                <?= $isPemasukan ? 'Pemasukan' : 'Pengeluaran' ?>
                                            <?php endif; ?>
                                            <?php if ($waktuTrx !== ''): ?>
                                                &bull; <?= e($waktuTrx) ?>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="text-sm font-bold <?= $isPemasukan ? 'text-green-600' : 'text-red-600' ?>">
                                        <?= $isPemasukan ? '+' : '-' ?><?= e(rupiah($trx['nominal'])) ?>
                                    </p>
                                    <?php if (!$isPasangan): ?>
                                        <span class="text-[11px] font-medium text-gray-400 group-hover:text-green-600 transition">Edit &rsaquo;</span>
                                    <?php endif; ?>
                                </div>
                        <?php if ($isPasangan): ?>
                            </div>
                        <?php else: ?>
                            </a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/komponen/bottom_nav.php'; ?>
