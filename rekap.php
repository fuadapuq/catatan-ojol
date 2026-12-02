<?php
require_once __DIR__ . '/auth/cek_login.php';

$userId = (int) $_SESSION['user_id'];

// Generate CSRF token jika belum ada (untuk aksi hapus transaksi langsung dari daftar)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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

// Daftar nama bulan Indonesia
$bulanSingkat = [
    1  => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5  => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9  => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];
$bulanPenuh = [
    1  => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5  => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9  => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

$formatTanggalId = function (string $ymd, bool $singkat = false) use ($bulanSingkat, $bulanPenuh): string {
    $dt = DateTime::createFromFormat('!Y-m-d', $ymd);
    if (!$dt) {
        return $ymd;
    }
    $m = (int) $dt->format('n');
    $namaBulan = $singkat ? ($bulanSingkat[$m] ?? '') : ($bulanPenuh[$m] ?? '');
    return $dt->format('j') . ' ' . $namaBulan . ' ' . $dt->format('Y');
};

// =========================================================
// 1. FILTER PERIODE (Semua rentang tanggal dihitung di PHP)
// =========================================================
$today        = date('Y-m-d');
$currentMonth = date('Y-m');
$currentYear  = (int) date('Y');
$minYear      = 2024;
$maxYear      = max($currentYear + 1, 2025);

$periode = (string) ($_GET['periode'] ?? 'harian');
if (!in_array($periode, ['harian', 'mingguan', 'bulanan', 'tahunan'], true)) {
    $periode = 'harian';
}

$tanggalInput = $today;
$bulanInput   = $currentMonth;
$tahunInput   = $currentYear;

$startDate    = $today;
$endDate      = $today;
$labelPeriode = '';

if ($periode === 'harian') {
    $rawTanggal = trim((string) ($_GET['tanggal'] ?? $today));
    $dt = DateTime::createFromFormat('!Y-m-d', $rawTanggal);
    if ($dt && $dt->format('Y-m-d') === $rawTanggal) {
        $tanggalInput = $rawTanggal;
    }
    $startDate    = $tanggalInput;
    $endDate      = $tanggalInput;
    $labelPeriode = 'Tanggal: ' . $formatTanggalId($tanggalInput, false);
} elseif ($periode === 'mingguan') {
    $rawTanggal = trim((string) ($_GET['tanggal'] ?? $today));
    $dt = DateTime::createFromFormat('!Y-m-d', $rawTanggal);
    if ($dt && $dt->format('Y-m-d') === $rawTanggal) {
        $tanggalInput = $rawTanggal;
    }
    $endDt     = DateTime::createFromFormat('!Y-m-d', $tanggalInput);
    $startDt   = (clone $endDt)->modify('-6 days');
    $startDate = $startDt->format('Y-m-d');
    $endDate   = $endDt->format('Y-m-d');
    $labelPeriode = 'Rentang 7 hari: ' . $formatTanggalId($startDate, true) . ' – ' . $formatTanggalId($endDate, true);
} elseif ($periode === 'bulanan') {
    $rawBulan = trim((string) ($_GET['bulan'] ?? $currentMonth));
    $dt = DateTime::createFromFormat('!Y-m', $rawBulan);
    if ($dt && $dt->format('Y-m') === $rawBulan) {
        $bulanInput = $rawBulan;
    }
    $bulanDt   = DateTime::createFromFormat('!Y-m', $bulanInput);
    $startDate = $bulanDt->format('Y-m-01');
    $endDate   = $bulanDt->format('Y-m-t');
    $mIdx      = (int) $bulanDt->format('n');
    $labelPeriode = 'Bulan: ' . ($bulanPenuh[$mIdx] ?? '') . ' ' . $bulanDt->format('Y');
} else {
    $rawTahun = filter_var(
        $_GET['tahun'] ?? $currentYear,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => $minYear, 'max_range' => $maxYear]]
    );
    if ($rawTahun !== false) {
        $tahunInput = (int) $rawTahun;
    }
    $startDate    = sprintf('%04d-01-01', $tahunInput);
    $endDate      = sprintf('%04d-12-31', $tahunInput);
    $labelPeriode = 'Tahun: ' . $tahunInput;
}

// =========================================================
// 2. KARTU RINGKASAN PERIODE (COALESCE(SUM(...), 0))
// =========================================================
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
     WHERE t.user_id = ?
       AND t.tanggal BETWEEN ? AND ?"
);
$stmtRingkasan->execute([$userId, $startDate, $endDate]);
$ringkasan = $stmtRingkasan->fetch();

$totalPemasukan      = (int) ($ringkasan['total_pemasukan'] ?? 0);
$totalPengeluaran    = (int) ($ringkasan['total_pengeluaran'] ?? 0);
$pendapatanBersih    = $totalPemasukan - $totalPengeluaran;
$kasTunaiBersih      = (int) ($ringkasan['pemasukan_tunai'] ?? 0) - (int) ($ringkasan['pengeluaran_tunai'] ?? 0);
$saldoNonTunaiBersih = (int) ($ringkasan['pemasukan_non_tunai'] ?? 0) - (int) ($ringkasan['pengeluaran_non_tunai'] ?? 0);

// =========================================================
// 3A. DATA GRAFIK 1: BAR CHART (ONLY_FULL_GROUP_BY SAFE)
// =========================================================
$barLabels    = [];
$barMasuk     = [];
$barKeluar    = [];
$barJudulSub  = '';

if ($periode === 'harian') {
    $barLabels   = ['Pemasukan', 'Pengeluaran'];
    $barMasuk    = [$totalPemasukan, $totalPengeluaran];
    $barJudulSub = 'Perbandingan total pemasukan dan pengeluaran harian';
} elseif ($periode === 'mingguan') {
    $stmtHarian = $pdo->prepare(
        "SELECT
            t.tanggal,
            COALESCE(SUM(CASE WHEN c.jenis = 'pemasukan' THEN t.nominal ELSE 0 END), 0) AS total_masuk,
            COALESCE(SUM(CASE WHEN c.jenis = 'pengeluaran' THEN t.nominal ELSE 0 END), 0) AS total_keluar
         FROM transactions t
         INNER JOIN categories c ON t.category_id = c.id
         WHERE t.user_id = ?
           AND t.tanggal BETWEEN ? AND ?
         GROUP BY t.tanggal
         ORDER BY t.tanggal ASC"
    );
    $stmtHarian->execute([$userId, $startDate, $endDate]);
    $mapTanggal = [];
    foreach ($stmtHarian->fetchAll() as $row) {
        $mapTanggal[$row['tanggal']] = [
            'masuk'  => (int) $row['total_masuk'],
            'keluar' => (int) $row['total_keluar'],
        ];
    }

    $cursor = DateTime::createFromFormat('!Y-m-d', $startDate);
    for ($i = 0; $i < 7; $i++) {
        $key = $cursor->format('Y-m-d');
        $barLabels[] = $cursor->format('d/m');
        $barMasuk[]  = $mapTanggal[$key]['masuk'] ?? 0;
        $barKeluar[] = $mapTanggal[$key]['keluar'] ?? 0;
        $cursor->modify('+1 day');
    }
    $barJudulSub = 'Pemasukan vs pengeluaran per tanggal (7 hari)';
} elseif ($periode === 'bulanan') {
    // Kelompokkan berdasarkan t.tanggal di SQL (aman ONLY_FULL_GROUP_BY), lalu agregasi Minggu 1–5 di PHP
    $stmtBulanan = $pdo->prepare(
        "SELECT
            t.tanggal,
            COALESCE(SUM(CASE WHEN c.jenis = 'pemasukan' THEN t.nominal ELSE 0 END), 0) AS total_masuk,
            COALESCE(SUM(CASE WHEN c.jenis = 'pengeluaran' THEN t.nominal ELSE 0 END), 0) AS total_keluar
         FROM transactions t
         INNER JOIN categories c ON t.category_id = c.id
         WHERE t.user_id = ?
           AND t.tanggal BETWEEN ? AND ?
         GROUP BY t.tanggal
         ORDER BY t.tanggal ASC"
    );
    $stmtBulanan->execute([$userId, $startDate, $endDate]);

    $mingguMasuk  = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
    $mingguKeluar = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];

    foreach ($stmtBulanan->fetchAll() as $row) {
        $hariKe   = (int) substr((string) $row['tanggal'], 8, 2);
        $mingguKe = min(5, max(1, (int) ceil($hariKe / 7)));
        $mingguMasuk[$mingguKe]  += (int) $row['total_masuk'];
        $mingguKeluar[$mingguKe] += (int) $row['total_keluar'];
    }

    for ($w = 1; $w <= 5; $w++) {
        $barLabels[] = 'Mgg ' . $w;
        $barMasuk[]  = $mingguMasuk[$w];
        $barKeluar[] = $mingguKeluar[$w];
    }
    $barJudulSub = 'Pemasukan vs pengeluaran per minggu (Minggu 1–5)';
} else {
    $stmtTahunan = $pdo->prepare(
        "SELECT
            MONTH(t.tanggal) AS bulan_ke,
            COALESCE(SUM(CASE WHEN c.jenis = 'pemasukan' THEN t.nominal ELSE 0 END), 0) AS total_masuk,
            COALESCE(SUM(CASE WHEN c.jenis = 'pengeluaran' THEN t.nominal ELSE 0 END), 0) AS total_keluar
         FROM transactions t
         INNER JOIN categories c ON t.category_id = c.id
         WHERE t.user_id = ?
           AND t.tanggal BETWEEN ? AND ?
         GROUP BY MONTH(t.tanggal)
         ORDER BY MONTH(t.tanggal) ASC"
    );
    $stmtTahunan->execute([$userId, $startDate, $endDate]);

    $mapBulan = [];
    foreach ($stmtTahunan->fetchAll() as $row) {
        $b = (int) $row['bulan_ke'];
        $mapBulan[$b] = [
            'masuk'  => (int) $row['total_masuk'],
            'keluar' => (int) $row['total_keluar'],
        ];
    }

    for ($m = 1; $m <= 12; $m++) {
        $barLabels[] = $bulanSingkat[$m];
        $barMasuk[]  = $mapBulan[$m]['masuk'] ?? 0;
        $barKeluar[] = $mapBulan[$m]['keluar'] ?? 0;
    }
    $barJudulSub = 'Pemasukan vs pengeluaran per bulan (Jan–Des)';
}

// =========================================================
// 3B. DATA GRAFIK 2: DOUGHNUT PENGELUARAN PER KATEGORI
// =========================================================
$stmtKatPengeluaran = $pdo->prepare(
    "SELECT
        c.id,
        c.nama_kategori,
        COALESCE(SUM(t.nominal), 0) AS total_nominal
     FROM transactions t
     INNER JOIN categories c ON t.category_id = c.id
     WHERE t.user_id = ?
       AND c.jenis = 'pengeluaran'
       AND t.tanggal BETWEEN ? AND ?
     GROUP BY c.id, c.nama_kategori
     HAVING COALESCE(SUM(t.nominal), 0) > 0
     ORDER BY total_nominal DESC, c.nama_kategori ASC"
);
$stmtKatPengeluaran->execute([$userId, $startDate, $endDate]);
$rawPengeluaranKat = $stmtKatPengeluaran->fetchAll();

$paletteWarna = [
    '#ef4444', // merah
    '#f59e0b', // amber
    '#3b82f6', // biru
    '#8b5cf6', // ungu
    '#ec4899', // pink
    '#14b8a6', // teal
    '#f97316', // oranye
    '#6366f1', // indigo
];

$totalSumPengeluaranKat = 0;
foreach ($rawPengeluaranKat as $row) {
    $totalSumPengeluaranKat += (int) $row['total_nominal'];
}

$pengeluaranKategori = [];
$doughnutLabels      = [];
$doughnutData        = [];
$doughnutColors      = [];

foreach ($rawPengeluaranKat as $idx => $row) {
    $nominalKat = (int) $row['total_nominal'];
    // Cegah division by zero
    $persenKat = ($totalSumPengeluaranKat > 0)
        ? round(($nominalKat / $totalSumPengeluaranKat) * 100, 1)
        : 0.0;
    $warna = $paletteWarna[$idx % count($paletteWarna)];

    $pengeluaranKategori[] = [
        'nama_kategori' => (string) $row['nama_kategori'],
        'nominal'       => $nominalKat,
        'persen'        => $persenKat,
        'warna'         => $warna,
    ];
    $doughnutLabels[] = (string) $row['nama_kategori'];
    $doughnutData[]   = $nominalKat;
    $doughnutColors[] = $warna;
}

// =========================================================
// 3C. INSIGHT OTOMATIS
// =========================================================
$insightUtama    = '';
$insightTambahan = '';

if (!empty($pengeluaranKategori)) {
    $terbesar     = $pengeluaranKategori[0];
    $insightUtama = 'Pengeluaran terbesar Anda pada periode ini adalah '
        . $terbesar['nama_kategori']
        . ' sebesar ' . rupiah($terbesar['nominal'])
        . ' (' . number_format($terbesar['persen'], 1, ',', '.') . '% dari total pengeluaran).';

    if ($totalPemasukan > 0) {
        $rasioKeluar = round(($totalPengeluaran / $totalPemasukan) * 100, 1);
        $rasioTeks   = number_format($rasioKeluar, 1, ',', '.');
        if ($rasioKeluar <= 30) {
            $insightTambahan = "Pengeluaran sangat efisien ({$rasioTeks}% dari total pemasukan). Pertahankan!";
        } elseif ($rasioKeluar <= 60) {
            $insightTambahan = "Total pengeluaran mengambil {$rasioTeks}% dari pemasukan. Masih cukup terkendali.";
        } else {
            $insightTambahan = "Pengeluaran mencapai {$rasioTeks}% dari pemasukan. Coba evaluasi pos terbesar agar sisa bersih lebih optimal.";
        }
    } else {
        $insightTambahan = 'Belum ada pemasukan tercatat pada periode ini.';
    }
} elseif ($totalPemasukan > 0) {
    $insightUtama    = 'Mantap! Belum ada pengeluaran pada periode ini.';
    $insightTambahan = 'Seluruh pemasukan sebesar ' . rupiah($totalPemasukan) . ' menjadi pendapatan bersih Anda.';
} else {
    $insightUtama    = 'Belum ada data transaksi pada periode ini.';
    $insightTambahan = 'Mulai catat pemasukan dan pengeluaran harian untuk melihat analisis otomatis.';
}

// =========================================================
// 4. DAFTAR RIWAYAT TRANSAKSI PERIODE TERPILIH
// =========================================================
$stmtRiwayat = $pdo->prepare(
    'SELECT
        t.id,
        t.metode_pembayaran,
        t.nominal,
        t.catatan,
        t.tanggal,
        t.created_at,
        c.nama_kategori,
        c.jenis
     FROM transactions t
     INNER JOIN categories c ON t.category_id = c.id
     WHERE t.user_id = ?
       AND t.tanggal BETWEEN ? AND ?
     ORDER BY t.tanggal DESC, t.id DESC'
);
$stmtRiwayat->execute([$userId, $startDate, $endDate]);
$daftarTransaksi = $stmtRiwayat->fetchAll();

// Payload JSON aman untuk Chart.js
$chartConfig = [
    'periode'        => $periode,
    'barLabels'      => $barLabels,
    'barMasuk'       => $barMasuk,
    'barKeluar'      => $barKeluar,
    'doughnutLabels' => $doughnutLabels,
    'doughnutData'   => $doughnutData,
    'doughnutColors' => $doughnutColors,
];
$chartConfigJson = json_encode(
    $chartConfig,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);

$page_title = 'Rekap & Analitik';
require_once __DIR__ . '/komponen/header.php';
?>

<!-- Header Rekap -->
<header class="bg-gradient-to-br from-green-600 to-emerald-700 text-white px-5 pt-6 pb-14 rounded-b-3xl">
    <h1 class="text-xl font-bold tracking-tight">Rekap &amp; Analitik</h1>
    <p class="text-xs text-green-100 mt-0.5">Pantau performa harian, mingguan, bulanan &amp; tahunan</p>
</header>

<main class="px-4 -mt-9 space-y-4">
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

    <!-- 1. FILTER PERIODE -->
    <section class="bg-white rounded-2xl shadow-md border border-gray-100 p-4">
        <div class="grid grid-cols-4 gap-1 p-1 bg-gray-100 rounded-xl" role="tablist">
            <?php
            $tabList = [
                'harian'   => 'Harian',
                'mingguan' => 'Mingguan',
                'bulanan'  => 'Bulanan',
                'tahunan'  => 'Tahunan',
            ];
            foreach ($tabList as $key => $label):
                $aktif = ($periode === $key);
            ?>
                <a
                    href="rekap.php?periode=<?= e($key) ?>"
                    role="tab"
                    aria-selected="<?= $aktif ? 'true' : 'false' ?>"
                    class="py-2.5 px-1 rounded-lg text-center text-xs font-bold transition <?= $aktif ? 'bg-green-600 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900' ?>"
                >
                    <?= e($label) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- Pemilih Rentang Waktu -->
        <form method="GET" action="rekap.php" class="mt-3 flex items-center gap-2">
            <input type="hidden" name="periode" value="<?= e($periode) ?>">

            <?php if ($periode === 'harian'): ?>
                <input
                    type="date"
                    name="tanggal"
                    value="<?= e($tanggalInput) ?>"
                    onchange="this.form.submit()"
                    aria-label="Pilih tanggal"
                    class="flex-1 rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm font-medium text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none"
                >
            <?php elseif ($periode === 'mingguan'): ?>
                <input
                    type="date"
                    name="tanggal"
                    value="<?= e($tanggalInput) ?>"
                    onchange="this.form.submit()"
                    aria-label="Pilih tanggal akhir rentang 7 hari"
                    class="flex-1 rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm font-medium text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none"
                >
            <?php elseif ($periode === 'bulanan'): ?>
                <input
                    type="month"
                    name="bulan"
                    value="<?= e($bulanInput) ?>"
                    onchange="this.form.submit()"
                    aria-label="Pilih bulan"
                    class="flex-1 rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm font-medium text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none"
                >
            <?php else: ?>
                <select
                    name="tahun"
                    onchange="this.form.submit()"
                    aria-label="Pilih tahun"
                    class="flex-1 rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm font-medium text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none"
                >
                    <?php for ($y = $maxYear; $y >= $minYear; $y--): ?>
                        <option value="<?= e((string) $y) ?>" <?= ($tahunInput === $y) ? 'selected' : '' ?>>
                            Tahun <?= e((string) $y) ?>
                        </option>
                    <?php endfor; ?>
                </select>
            <?php endif; ?>

            <button
                type="submit"
                class="rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white text-sm font-semibold px-4 py-2.5 shrink-0 transition"
            >
                Tampilkan
            </button>
        </form>

        <p class="text-xs text-gray-500 mt-2.5 flex items-center gap-1.5">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-green-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            </svg>
            <span class="font-medium text-gray-700"><?= e($labelPeriode) ?></span>
        </p>
    </section>

    <!-- 2. KARTU RINGKASAN PERIODE -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 space-y-3">
        <div class="flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Pendapatan Bersih</span>
            <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-green-50 text-green-700 border border-green-100">
                <?= e($tabList[$periode]) ?>
            </span>
        </div>

        <p class="text-2xl font-extrabold tracking-tight <?= $pendapatanBersih < 0 ? 'text-red-600' : 'text-gray-900' ?>">
            <?= e(rupiah($pendapatanBersih)) ?>
        </p>

        <!-- Masuk & Keluar -->
        <div class="grid grid-cols-2 gap-2.5 pt-2 border-t border-gray-100">
            <div class="rounded-xl bg-green-50/70 border border-green-100 p-3">
                <p class="text-[11px] font-semibold text-green-700">Total Pemasukan</p>
                <p class="text-sm font-bold text-green-700 mt-0.5 truncate"><?= e(rupiah($totalPemasukan)) ?></p>
            </div>
            <div class="rounded-xl bg-red-50/70 border border-red-100 p-3">
                <p class="text-[11px] font-semibold text-red-600">Total Pengeluaran</p>
                <p class="text-sm font-bold text-red-600 mt-0.5 truncate"><?= e(rupiah($totalPengeluaran)) ?></p>
            </div>
        </div>

        <!-- Tunai & Non-Tunai -->
        <div class="grid grid-cols-2 gap-2.5">
            <div class="rounded-xl bg-amber-50/60 border border-amber-100 p-3">
                <p class="text-[11px] font-semibold text-amber-800">Kas Tunai Bersih</p>
                <p class="text-sm font-bold mt-0.5 truncate <?= $kasTunaiBersih < 0 ? 'text-red-600' : 'text-gray-900' ?>">
                    <?= e(rupiah($kasTunaiBersih)) ?>
                </p>
            </div>
            <div class="rounded-xl bg-blue-50/60 border border-blue-100 p-3">
                <p class="text-[11px] font-semibold text-blue-800">Saldo Non-Tunai Bersih</p>
                <p class="text-sm font-bold mt-0.5 truncate <?= $saldoNonTunaiBersih < 0 ? 'text-red-600' : 'text-gray-900' ?>">
                    <?= e(rupiah($saldoNonTunaiBersih)) ?>
                </p>
            </div>
        </div>
    </section>

    <!-- 3A. GRAFIK 1: BAR CHART PEMASUKAN VS PENGELUARAN -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4">
        <div class="mb-3">
            <h2 class="text-sm font-bold text-gray-900">Pemasukan vs Pengeluaran</h2>
            <p class="text-xs text-gray-500 mt-0.5"><?= e($barJudulSub) ?></p>
        </div>
        <div class="relative h-56 w-full">
            <canvas id="chartBarKeuangan"></canvas>
        </div>
    </section>

    <!-- 3B. GRAFIK 2: DOUGHNUT CHART DISTRIBUSI PENGELUARAN + INSIGHT -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4">
        <div class="mb-3">
            <h2 class="text-sm font-bold text-gray-900">Distribusi Pengeluaran per Kategori</h2>
            <p class="text-xs text-gray-500 mt-0.5">Proporsi biaya operasional pada periode terpilih</p>
        </div>

        <?php if (!empty($pengeluaranKategori)): ?>
            <div class="relative h-52 w-full max-w-[240px] mx-auto">
                <canvas id="chartDoughnutPengeluaran"></canvas>
            </div>

            <!-- Keterangan Nominal & Persentase per Kategori -->
            <ul class="mt-4 space-y-2 border-t border-gray-100 pt-3">
                <?php foreach ($pengeluaranKategori as $kat): ?>
                    <li class="flex items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-3 h-3 rounded-full shrink-0" style="background-color: <?= e($kat['warna']) ?>"></span>
                            <span class="font-semibold text-gray-800 truncate"><?= e($kat['nama_kategori']) ?></span>
                        </div>
                        <div class="text-right shrink-0">
                            <span class="font-bold text-gray-900"><?= e(rupiah($kat['nominal'])) ?></span>
                            <span class="text-gray-500 ml-1">(<?= e(number_format($kat['persen'], 1, ',', '.')) ?>%)</span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <div class="rounded-xl bg-gray-50 border border-dashed border-gray-200 py-8 px-4 text-center">
                <p class="text-xs font-semibold text-gray-600">Belum ada pengeluaran pada periode ini</p>
                <p class="text-[11px] text-gray-400 mt-1">Grafik kategori akan muncul otomatis saat ada catatan pengeluaran.</p>
            </div>
        <?php endif; ?>

        <!-- Kotak Insight Otomatis -->
        <div class="mt-4 rounded-xl bg-emerald-50 border border-emerald-200/80 p-3.5 flex items-start gap-2.5">
            <span class="w-7 h-7 rounded-lg bg-green-600 text-white flex items-center justify-center shrink-0 mt-0.5">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 18v-5.25m0 0a6.01 6.01 0 001.5-.189m-1.5.189a6.01 6.01 0 01-1.5-.189m3.75 7.478a12.06 12.06 0 01-4.5 0m3.75 2.383a14.406 14.406 0 01-3 0M14.25 18v-.192c0-.983.658-1.823 1.508-2.316a7.5 7.5 0 10-7.517 0c.85.493 1.509 1.333 1.509 2.316V18" />
                </svg>
            </span>
            <div class="min-w-0 text-xs leading-relaxed">
                <p class="font-bold text-emerald-900">Insight Otomatis</p>
                <p class="text-emerald-800 mt-0.5"><?= e($insightUtama) ?></p>
                <?php if ($insightTambahan !== ''): ?>
                    <p class="text-emerald-700/90 mt-1"><?= e($insightTambahan) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- 4. DAFTAR RIWAYAT TRANSAKSI PERIODE TERPILIH -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-bold text-gray-900">Riwayat Transaksi</h2>
            <span class="text-xs font-semibold text-gray-500 bg-gray-100 px-2.5 py-0.5 rounded-full">
                <?= e((string) count($daftarTransaksi)) ?> Catatan
            </span>
        </div>

        <?php if (empty($daftarTransaksi)): ?>
            <div class="text-center py-7 px-3">
                <p class="text-sm font-semibold text-gray-700">Tidak ada transaksi pada periode ini</p>
                <p class="text-xs text-gray-500 mt-1">Coba pilih rentang waktu lain atau tambahkan catatan baru.</p>
                <a href="catat.php" class="inline-flex items-center justify-center gap-1.5 mt-4 px-5 py-2.5 rounded-xl bg-green-600 hover:bg-green-700 text-white text-xs font-semibold shadow-sm transition">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                    <span>Catat Transaksi</span>
                </a>
            </div>
        <?php else: ?>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($daftarTransaksi as $trx): ?>
                    <?php
                    $isPemasukan = ($trx['jenis'] === 'pemasukan');
                    $isTunai     = ($trx['metode_pembayaran'] === 'tunai');
                    $catatanTrx  = trim((string) ($trx['catatan'] ?? ''));
                    $tglLabel    = $formatTanggalId((string) $trx['tanggal'], true);
                    ?>
                    <li class="py-3 first:pt-1 last:pb-1">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-start gap-2.5 min-w-0">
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
                                        <?= e($tglLabel) ?>
                                        <?php if ($catatanTrx !== ''): ?>
                                            &bull; <?= e($catatanTrx) ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>

                            <div class="text-right shrink-0">
                                <p class="text-sm font-bold <?= $isPemasukan ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= $isPemasukan ? '+' : '-' ?><?= e(rupiah($trx['nominal'])) ?>
                                </p>
                                <div class="flex items-center justify-end gap-2 mt-1">
                                    <a href="edit.php?id=<?= e((string) $trx['id']) ?>" class="text-[11px] font-semibold text-green-600 hover:text-green-700 hover:underline">
                                        Edit
                                    </a>
                                    <span class="text-gray-300 text-[10px]">|</span>
                                    <form method="POST" action="proses/hapus_transaksi.php" class="inline" onsubmit="return confirm('Yakin ingin menghapus catatan ini?');">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="id" value="<?= e((string) $trx['id']) ?>">
                                        <button type="submit" class="text-[11px] font-semibold text-red-500 hover:text-red-700 hover:underline">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>

<script>
    (function () {
        if (typeof Chart === 'undefined') return;

        var dataCfg = <?= $chartConfigJson ?>;

        function formatRupiah(angka) {
            var val = Number(angka) || 0;
            var prefix = val < 0 ? '-Rp ' : 'Rp ';
            return prefix + Math.abs(Math.round(val)).toLocaleString('id-ID');
        }

        function formatAxisSingkat(angka) {
            var val = Number(angka) || 0;
            if (Math.abs(val) >= 1000000) {
                return (val / 1000000).toFixed(1).replace('.0', '') + 'jt';
            }
            if (Math.abs(val) >= 1000) {
                return Math.round(val / 1000) + 'rb';
            }
            return String(val);
        }

        // 1. Bar Chart: Pemasukan vs Pengeluaran
        var barCanvas = document.getElementById('chartBarKeuangan');
        if (barCanvas) {
            var isHarian = dataCfg.periode === 'harian';
            var barDatasets = isHarian
                ? [
                    {
                        label: 'Nominal',
                        data: dataCfg.barMasuk,
                        backgroundColor: ['#16a34a', '#ef4444'],
                        borderRadius: 8,
                        maxBarThickness: 56
                    }
                ]
                : [
                    {
                        label: 'Pemasukan',
                        data: dataCfg.barMasuk,
                        backgroundColor: '#16a34a',
                        borderRadius: 5
                    },
                    {
                        label: 'Pengeluaran',
                        data: dataCfg.barKeluar,
                        backgroundColor: '#ef4444',
                        borderRadius: 5
                    }
                ];

            new Chart(barCanvas, {
                type: 'bar',
                data: {
                    labels: dataCfg.barLabels,
                    datasets: barDatasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: !isHarian,
                            position: 'bottom',
                            labels: {
                                boxWidth: 12,
                                usePointStyle: true,
                                pointStyle: 'circle',
                                font: { size: 11 }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function (ctx) {
                                    var lbl = isHarian ? ctx.label : ctx.dataset.label;
                                    return lbl + ': ' + formatRupiah(ctx.parsed.y);
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { font: { size: 10 } }
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: '#f3f4f6' },
                            ticks: {
                                font: { size: 10 },
                                callback: function (value) {
                                    return formatAxisSingkat(value);
                                }
                            }
                        }
                    }
                }
            });
        }

        // 2. Doughnut Chart: Distribusi Pengeluaran per Kategori
        var doughnutCanvas = document.getElementById('chartDoughnutPengeluaran');
        if (doughnutCanvas && dataCfg.doughnutData && dataCfg.doughnutData.length > 0) {
            new Chart(doughnutCanvas, {
                type: 'doughnut',
                data: {
                    labels: dataCfg.doughnutLabels,
                    datasets: [
                        {
                            data: dataCfg.doughnutData,
                            backgroundColor: dataCfg.doughnutColors,
                            borderWidth: 2,
                            borderColor: '#ffffff',
                            hoverOffset: 6
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '62%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function (ctx) {
                                    var total = ctx.dataset.data.reduce(function (a, b) { return a + b; }, 0);
                                    var val = ctx.parsed || 0;
                                    var pct = total > 0 ? ((val / total) * 100).toFixed(1) : '0.0';
                                    return ctx.label + ': ' + formatRupiah(val) + ' (' + pct + '%)';
                                }
                            }
                        }
                    }
                }
            });
        }
    })();
</script>

<?php require_once __DIR__ . '/komponen/bottom_nav.php'; ?>
