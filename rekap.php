<?php
require_once __DIR__ . '/auth/cek_login.php';
require_role(['driver', 'pasangan']);

$isPasangan         = (($_SESSION['user_role'] ?? '') === 'pasangan');
$targetUserId       = get_effective_driver_id();
$belumTertaut       = false;
$namaDriverDipantau = (string) ($_SESSION['user_nama'] ?? 'Driver');

if ($isPasangan) {
    if ($targetUserId > 0) {
        $stmtDrv = $pdo->prepare("SELECT id, nama FROM users WHERE id = ? AND role = 'driver' LIMIT 1");
        $stmtDrv->execute([$targetUserId]);
        $drvRow = $stmtDrv->fetch();

        if ($drvRow) {
            $namaDriverDipantau = (string) $drvRow['nama'];
        } else {
            $belumTertaut = true;
        }
    } else {
        $belumTertaut = true;
    }
}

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

$startDate       = $today;
$endDate         = $today;
$labelPeriode    = '';
$pdfPeriodeLabel = '';
$pdfNamaFile     = 'Rekap_Catatan_Ojol_' . $periode . '.pdf';

if ($periode === 'harian') {
    $rawTanggal = trim((string) ($_GET['tanggal'] ?? $today));
    $dt = DateTime::createFromFormat('!Y-m-d', $rawTanggal);
    if ($dt && $dt->format('Y-m-d') === $rawTanggal) {
        $tanggalInput = $rawTanggal;
    }
    $startDate       = $tanggalInput;
    $endDate         = $tanggalInput;
    $labelPeriode    = 'Tanggal: ' . $formatTanggalId($tanggalInput, false);
    $pdfPeriodeLabel = 'Harian (' . $formatTanggalId($tanggalInput, true) . ')';
    $pdfNamaFile     = 'Rekap_Catatan_Ojol_Harian_' . $tanggalInput . '.pdf';
} elseif ($periode === 'mingguan') {
    $rawTanggal = trim((string) ($_GET['tanggal'] ?? $today));
    $dt = DateTime::createFromFormat('!Y-m-d', $rawTanggal);
    if ($dt && $dt->format('Y-m-d') === $rawTanggal) {
        $tanggalInput = $rawTanggal;
    }
    $endDt           = DateTime::createFromFormat('!Y-m-d', $tanggalInput);
    $startDt         = (clone $endDt)->modify('-6 days');
    $startDate       = $startDt->format('Y-m-d');
    $endDate         = $endDt->format('Y-m-d');
    $labelPeriode    = 'Rentang 7 hari: ' . $formatTanggalId($startDate, true) . ' – ' . $formatTanggalId($endDate, true);
    $pdfPeriodeLabel = 'Mingguan (' . $formatTanggalId($startDate, true) . ' - ' . $formatTanggalId($endDate, true) . ')';
    $pdfNamaFile     = 'Rekap_Catatan_Ojol_Mingguan_' . $startDate . '_sd_' . $endDate . '.pdf';
} elseif ($periode === 'bulanan') {
    $rawBulan = trim((string) ($_GET['bulan'] ?? $currentMonth));
    $dt = DateTime::createFromFormat('!Y-m', $rawBulan);
    if ($dt && $dt->format('Y-m') === $rawBulan) {
        $bulanInput = $rawBulan;
    }
    $bulanDt         = DateTime::createFromFormat('!Y-m', $bulanInput);
    $startDate       = $bulanDt->format('Y-m-01');
    $endDate         = $bulanDt->format('Y-m-t');
    $mIdx            = (int) $bulanDt->format('n');
    $namaBulanLengkap = ($bulanPenuh[$mIdx] ?? '') . ' ' . $bulanDt->format('Y');
    $labelPeriode    = 'Bulan: ' . $namaBulanLengkap;
    $pdfPeriodeLabel = 'Bulanan (' . $namaBulanLengkap . ')';
    $pdfNamaFile     = 'Rekap_Catatan_Ojol_Bulanan_' . $bulanInput . '.pdf';
} else {
    $rawTahun = filter_var(
        $_GET['tahun'] ?? $currentYear,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => $minYear, 'max_range' => $maxYear]]
    );
    if ($rawTahun !== false) {
        $tahunInput = (int) $rawTahun;
    }
    $startDate       = sprintf('%04d-01-01', $tahunInput);
    $endDate         = sprintf('%04d-12-31', $tahunInput);
    $labelPeriode    = 'Tahun: ' . $tahunInput;
    $pdfPeriodeLabel = 'Tahunan (' . $tahunInput . ')';
    $pdfNamaFile     = 'Rekap_Catatan_Ojol_Tahunan_' . $tahunInput . '.pdf';
}

// =========================================================
// 2. KARTU RINGKASAN PERIODE (COALESCE(SUM(...), 0))
// =========================================================
$totalPemasukan      = 0;
$totalPengeluaran    = 0;
$pendapatanBersih    = 0;
$kasTunaiBersih      = 0;
$saldoNonTunaiBersih = 0;

$barLabels           = [];
$barMasuk            = [];
$barKeluar           = [];
$barJudulSub         = '';

$pengeluaranKategori = [];
$doughnutLabels      = [];
$doughnutData        = [];
$doughnutColors      = [];

$insightUtama        = '';
$insightTambahan     = '';
$daftarTransaksi     = [];

$totalJamOnbid       = 0.0;
$totalOrderPeriode   = 0;
$bersihPerJam        = null;
$pemasukanPerOrder   = null;
$platformPemasukan   = [];
$hariPalingGacor     = null;

$formatJamId = function (float $jam): string {
    $str = number_format($jam, 1, ',', '.');
    $str = rtrim($str, '0');
    $str = rtrim($str, ',');
    return $str . ' jam';
};

if (!$belumTertaut) {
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
$stmtRingkasan->execute([$targetUserId, $startDate, $endDate]);
$ringkasan = $stmtRingkasan->fetch();

$totalPemasukan      = (int) ($ringkasan['total_pemasukan'] ?? 0);
$totalPengeluaran    = (int) ($ringkasan['total_pengeluaran'] ?? 0);
$pendapatanBersih    = $totalPemasukan - $totalPengeluaran;
$kasTunaiBersih      = (int) ($ringkasan['pemasukan_tunai'] ?? 0) - (int) ($ringkasan['pengeluaran_tunai'] ?? 0);
$saldoNonTunaiBersih = (int) ($ringkasan['pemasukan_non_tunai'] ?? 0) - (int) ($ringkasan['pengeluaran_non_tunai'] ?? 0);

// =========================================================
// 3A. DATA GRAFIK 1: BAR CHART (ONLY_FULL_GROUP_BY SAFE)
// =========================================================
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
    $stmtHarian->execute([$targetUserId, $startDate, $endDate]);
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
    $stmtBulanan->execute([$targetUserId, $startDate, $endDate]);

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
    $stmtTahunan->execute([$targetUserId, $startDate, $endDate]);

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
$stmtKatPengeluaran->execute([$targetUserId, $startDate, $endDate]);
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
if (!empty($pengeluaranKategori)) {
    $terbesar     = $pengeluaranKategori[0];
    $insightUtama = 'Pengeluaran terbesar pada periode ini adalah '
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
    $insightTambahan = 'Seluruh pemasukan sebesar ' . rupiah($totalPemasukan) . ' menjadi pendapatan bersih.';
} else {
    $insightUtama    = 'Belum ada data transaksi pada periode ini.';
    $insightTambahan = 'Data analisis otomatis akan muncul setelah transaksi tercatat.';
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
$stmtRiwayat->execute([$targetUserId, $startDate, $endDate]);
$daftarTransaksi = $stmtRiwayat->fetchAll();

// =========================================================
// 5. ANALISIS PERFORMA OJOL (Efisiensi, Multi-Platform, Hari Paling Gacor)
// =========================================================
// 5A. Efisiensi Jam On-Bid & Order Periode Ini
try {
    $stmtEfisiensi = $pdo->prepare(
        'SELECT
            COALESCE(SUM(jam_onbid), 0) AS total_jam,
            COALESCE(SUM(jumlah_order), 0) AS total_order
         FROM work_logs
         WHERE user_id = ?
           AND tanggal BETWEEN ? AND ?'
    );
    $stmtEfisiensi->execute([$targetUserId, $startDate, $endDate]);
    $efRow = $stmtEfisiensi->fetch();

    $totalJamOnbid     = (float) ($efRow['total_jam'] ?? 0);
    $totalOrderPeriode = (int) ($efRow['total_order'] ?? 0);
    $bersihPerJam      = ($totalJamOnbid > 0) ? (int) round($pendapatanBersih / $totalJamOnbid) : null;
    $pemasukanPerOrder = ($totalOrderPeriode > 0) ? (int) round($totalPemasukan / $totalOrderPeriode) : null;
} catch (PDOException $ex) {
    $totalJamOnbid     = 0.0;
    $totalOrderPeriode = 0;
    $bersihPerJam      = null;
    $pemasukanPerOrder = null;
}

// 5B. Perbandingan Multi-Platform (Sumber Pemasukan, patuh ONLY_FULL_GROUP_BY)
$stmtPlatform = $pdo->prepare(
    "SELECT
        c.id,
        c.nama_kategori,
        COUNT(t.id) AS jumlah_trx,
        COALESCE(SUM(t.nominal), 0) AS total_nominal
     FROM transactions t
     INNER JOIN categories c ON t.category_id = c.id
     WHERE t.user_id = ?
       AND c.jenis = 'pemasukan'
       AND t.tanggal BETWEEN ? AND ?
     GROUP BY c.id, c.nama_kategori
     HAVING COALESCE(SUM(t.nominal), 0) > 0
     ORDER BY total_nominal DESC, c.nama_kategori ASC"
);
$stmtPlatform->execute([$targetUserId, $startDate, $endDate]);
$rawPlatform = $stmtPlatform->fetchAll();

$totalSumPlatform = 0;
foreach ($rawPlatform as $pRow) {
    $totalSumPlatform += (int) $pRow['total_nominal'];
}

foreach ($rawPlatform as $pRow) {
    $nomPlat = (int) $pRow['total_nominal'];
    $pctPlat = ($totalSumPlatform > 0)
        ? round(($nomPlat / $totalSumPlatform) * 100, 1)
        : 0.0;

    $platformPemasukan[] = [
        'nama_kategori' => (string) $pRow['nama_kategori'],
        'jumlah_trx'    => (int) $pRow['jumlah_trx'],
        'nominal'       => $nomPlat,
        'persen'        => $pctPlat,
    ];
}

// 5C. Sorotan Hari Paling Gacor (khusus mingguan, bulanan, tahunan)
if (in_array($periode, ['mingguan', 'bulanan', 'tahunan'], true) && !empty($daftarTransaksi)) {
    $namaHariMap = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];
    $bersihPerHari = [];

    foreach ($daftarTransaksi as $trx) {
        $dtTrx = DateTime::createFromFormat('!Y-m-d', (string) $trx['tanggal']);
        if (!$dtTrx) {
            continue;
        }
        $dow = (int) $dtTrx->format('N');
        if (!isset($bersihPerHari[$dow])) {
            $bersihPerHari[$dow] = 0;
        }
        $nom = (int) $trx['nominal'];
        $bersihPerHari[$dow] += ($trx['jenis'] === 'pemasukan') ? $nom : -$nom;
    }

    if (!empty($bersihPerHari)) {
        arsort($bersihPerHari, SORT_NUMERIC);
        $topDow = (int) array_key_first($bersihPerHari);
        $hariPalingGacor = [
            'hari'          => $namaHariMap[$topDow] ?? '-',
            'total_bersih'  => (int) $bersihPerHari[$topDow],
        ];
    }
}
}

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

// Payload JSON aman untuk ekspor Laporan PDF (jsPDF + AutoTable)
$pdfTransaksi = [];
foreach ($daftarTransaksi as $trx) {
    $catatanPdf = trim((string) ($trx['catatan'] ?? ''));
    $pdfTransaksi[] = [
        'tanggal'     => $formatTanggalId((string) $trx['tanggal'], true),
        'kategori'    => (string) $trx['nama_kategori'],
        'jenis'       => ($trx['jenis'] === 'pemasukan') ? 'Pemasukan' : 'Pengeluaran',
        'metode'      => ($trx['metode_pembayaran'] === 'tunai') ? 'Tunai' : 'Non-Tunai',
        'catatan'     => ($catatanPdf !== '') ? $catatanPdf : '-',
        'nominal'     => (int) $trx['nominal'],
        'isPemasukan' => ($trx['jenis'] === 'pemasukan'),
    ];
}

$pdfJamDanOrder = ($totalJamOnbid > 0 || $totalOrderPeriode > 0)
    ? ($formatJamId($totalJamOnbid) . ' / ' . number_format($totalOrderPeriode, 0, ',', '.') . ' order')
    : '-';

$pdfPlatformTeratas = '-';
if (!empty($platformPemasukan)) {
    $topPlat = $platformPemasukan[0];
    $pdfPlatformTeratas = $topPlat['nama_kategori']
        . ' (' . rupiah($topPlat['nominal']) . ' / '
        . number_format($topPlat['persen'], 1, ',', '.') . '%)';
}

$pdfPayload = [
    'namaDriver'   => $namaDriverDipantau,
    'periodeLabel' => $pdfPeriodeLabel,
    'tanggalCetak' => $formatTanggalId($today, false) . ', ' . date('H:i') . ' WIB',
    'namaFile'     => $pdfNamaFile,
    'ringkasan'    => [
        'totalPemasukan'      => $totalPemasukan,
        'totalPengeluaran'    => $totalPengeluaran,
        'pendapatanBersih'    => $pendapatanBersih,
        'kasTunaiBersih'      => $kasTunaiBersih,
        'saldoNonTunaiBersih' => $saldoNonTunaiBersih,
    ],
    'performa'     => [
        'jamDanOrder'     => $pdfJamDanOrder,
        'bersihPerJam'    => $bersihPerJam,
        'platformTeratas' => $pdfPlatformTeratas,
    ],
    'transaksi'    => $pdfTransaksi,
];
$pdfPayloadJson = json_encode(
    $pdfPayload,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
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

    <?php if ($isPasangan && $belumTertaut): ?>
        <!-- Kartu Informasi Belum Tertaut ke Driver -->
        <section class="bg-white rounded-2xl shadow-md border border-amber-200 p-6 text-center">
            <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-amber-50 text-amber-600 mb-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />
                </svg>
            </div>
            <h2 class="text-base font-bold text-gray-900">Akun Belum Tertaut ke Driver</h2>
            <p class="text-xs text-gray-600 mt-1.5 leading-relaxed">
                Rekap dan analitik belum dapat ditampilkan karena akun Anda belum tertaut ke akun Driver Ojol. Silakan masukkan kode tautan di halaman Profil.
            </p>
            <a href="profil.php" class="inline-flex items-center justify-center gap-1.5 mt-4 px-5 py-3 rounded-xl bg-green-600 hover:bg-green-700 text-white text-sm font-semibold shadow-sm transition">
                <span>Buka Halaman Profil</span>
            </a>
        </section>
    <?php else: ?>
        <?php if ($isPasangan): ?>
            <!-- Badge Tipis Mode Pantau -->
            <div class="rounded-xl bg-indigo-50 border border-indigo-200 px-3.5 py-2.5 text-xs text-indigo-900 flex items-center gap-2 shadow-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-indigo-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <span class="truncate"><strong class="font-bold">Mode Pantau (Read-Only)</strong> &mdash; <?= e($namaDriverDipantau) ?></span>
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
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <span class="text-xs font-semibold uppercase tracking-wider text-gray-500">Pendapatan Bersih</span>
                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-50 text-green-700 border border-green-100 shrink-0">
                    <?= e($tabList[$periode]) ?>
                </span>
            </div>
            <button
                type="button"
                id="btn-unduh-pdf"
                class="inline-flex items-center gap-1.5 rounded-xl bg-red-600 hover:bg-red-700 active:bg-red-800 text-white text-xs font-semibold px-3 py-2 shadow-sm transition shrink-0"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m.75 12l3 3m0 0l3-3m-3 3v-6m-1.5-9H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                </svg>
                <span>Unduh PDF</span>
            </button>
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

    <!-- 3C. ANALISIS PERFORMA OJOL (Efisiensi Kerja, Multi-Platform, Hari Paling Gacor) -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4 space-y-4">
        <div>
            <h2 class="text-sm font-bold text-gray-900">Analisis Performa Ojol</h2>
            <p class="text-xs text-gray-500 mt-0.5">Efisiensi jam on-bid dan perbandingan sumber pemasukan</p>
        </div>

        <!-- A. Efisiensi Kerja Periode Ini -->
        <div class="space-y-2.5">
            <h3 class="text-xs font-bold uppercase tracking-wider text-gray-500">Efisiensi Kerja Periode Ini</h3>
            <div class="grid grid-cols-2 gap-2.5">
                <div class="rounded-xl bg-gray-50 border border-gray-100 p-3">
                    <p class="text-[11px] font-semibold text-gray-500">Total Jam On-Bid</p>
                    <p class="text-sm font-bold text-gray-900 mt-0.5 truncate">
                        <?= $totalJamOnbid > 0 ? e($formatJamId($totalJamOnbid)) : '-' ?>
                    </p>
                </div>
                <div class="rounded-xl bg-gray-50 border border-gray-100 p-3">
                    <p class="text-[11px] font-semibold text-gray-500">Total Order</p>
                    <p class="text-sm font-bold text-gray-900 mt-0.5 truncate">
                        <?= $totalOrderPeriode > 0 ? e(number_format($totalOrderPeriode, 0, ',', '.') . ' order') : '-' ?>
                    </p>
                </div>
                <div class="rounded-xl bg-emerald-50/70 border border-emerald-100 p-3">
                    <p class="text-[11px] font-semibold text-emerald-700">Bersih / Jam</p>
                    <p class="text-sm font-bold mt-0.5 truncate <?= ($bersihPerJam !== null && $bersihPerJam < 0) ? 'text-red-600' : 'text-emerald-800' ?>">
                        <?= $bersihPerJam !== null ? e(rupiah($bersihPerJam)) : '-' ?>
                    </p>
                </div>
                <div class="rounded-xl bg-blue-50/70 border border-blue-100 p-3">
                    <p class="text-[11px] font-semibold text-blue-700">Pemasukan / Order</p>
                    <p class="text-sm font-bold text-blue-800 mt-0.5 truncate">
                        <?= $pemasukanPerOrder !== null ? e(rupiah($pemasukanPerOrder)) : '-' ?>
                    </p>
                </div>
            </div>

            <?php if ($totalJamOnbid <= 0 && $totalOrderPeriode <= 0): ?>
                <p class="text-[11px] text-gray-500 bg-gray-50 rounded-xl px-3 py-2 border border-dashed border-gray-200">
                    Belum ada log jam on-bid pada periode ini.
                </p>
            <?php endif; ?>
        </div>

        <!-- B. Perbandingan Multi-Platform (Sumber Pemasukan) -->
        <div class="space-y-2.5 pt-3 border-t border-gray-100">
            <h3 class="text-xs font-bold uppercase tracking-wider text-gray-500">Perbandingan Multi-Platform</h3>

            <?php if (empty($platformPemasukan)): ?>
                <div class="rounded-xl bg-gray-50 border border-dashed border-gray-200 py-6 px-4 text-center">
                    <p class="text-xs font-semibold text-gray-600">Belum ada pemasukan pada periode ini</p>
                    <p class="text-[11px] text-gray-400 mt-1">Peringkat platform akan muncul otomatis setelah pemasukan tercatat.</p>
                </div>
            <?php else: ?>
                <ul class="space-y-3">
                    <?php foreach ($platformPemasukan as $idx => $plat): ?>
                        <?php $isTop = ($idx === 0); ?>
                        <li>
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="font-bold text-gray-900 truncate"><?= e($plat['nama_kategori']) ?></span>
                                    <?php if ($isTop): ?>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-green-100 text-green-700 shrink-0">
                                            Paling Gacor
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <span class="font-bold text-gray-900 shrink-0"><?= e(rupiah($plat['nominal'])) ?></span>
                            </div>
                            <div class="w-full bg-gray-100 rounded-full h-2 mt-1.5 overflow-hidden">
                                <div class="h-2 rounded-full <?= $isTop ? 'bg-green-600' : 'bg-emerald-400' ?>" style="width: <?= e((string) min(100, max(0, $plat['persen']))) ?>%"></div>
                            </div>
                            <div class="flex items-center justify-between text-[11px] text-gray-500 mt-1">
                                <span><?= e((string) $plat['jumlah_trx']) ?> transaksi</span>
                                <span class="font-semibold text-gray-700"><?= e(number_format($plat['persen'], 1, ',', '.')) ?>%</span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <!-- C. Sorotan Hari Paling Gacor (Mingguan, Bulanan, Tahunan) -->
        <?php if ($hariPalingGacor !== null): ?>
            <div class="pt-1">
                <div class="rounded-xl bg-amber-50 border border-amber-200 p-3.5 flex items-start gap-2.5">
                    <span class="w-7 h-7 rounded-lg bg-amber-500 text-white flex items-center justify-center shrink-0 mt-0.5">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z" />
                        </svg>
                    </span>
                    <div class="text-xs leading-relaxed text-amber-900">
                        <p class="font-bold">Hari Paling Gacor</p>
                        <p class="mt-0.5">
                            Hari paling produktif pada periode ini adalah <strong class="font-bold"><?= e($hariPalingGacor['hari']) ?></strong>
                            dengan total bersih <strong class="font-bold"><?= e(rupiah($hariPalingGacor['total_bersih'])) ?></strong>.
                        </p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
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
                <?php if ($isPasangan): ?>
                    <p class="text-xs text-gray-500 mt-1">Coba pilih rentang waktu lain untuk melihat riwayat transaksi driver.</p>
                <?php else: ?>
                    <p class="text-xs text-gray-500 mt-1">Coba pilih rentang waktu lain atau tambahkan catatan baru.</p>
                    <a href="catat.php" class="inline-flex items-center justify-center gap-1.5 mt-4 px-5 py-2.5 rounded-xl bg-green-600 hover:bg-green-700 text-white text-xs font-semibold shadow-sm transition">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span>Catat Transaksi</span>
                    </a>
                <?php endif; ?>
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
                                <?php if (!$isPasangan): ?>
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
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</main>

<?php if (!$belumTertaut): ?>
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

        function getChartPalette(isDark) {
            return isDark
                ? {
                    tickColor: '#cbd5e1',
                    legendColor: '#e2e8f0',
                    gridColor: 'rgba(148, 163, 184, 0.18)',
                    doughnutBorder: '#1e293b'
                }
                : {
                    tickColor: '#6b7280',
                    legendColor: '#374151',
                    gridColor: '#f3f4f6',
                    doughnutBorder: '#ffffff'
                };
        }

        var initialPalette = getChartPalette(document.documentElement.classList.contains('dark'));
        var barChartInstance = null;
        var doughnutChartInstance = null;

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

            barChartInstance = new Chart(barCanvas, {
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
                                color: initialPalette.legendColor,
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
                            ticks: {
                                color: initialPalette.tickColor,
                                font: { size: 10 }
                            }
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: initialPalette.gridColor },
                            ticks: {
                                color: initialPalette.tickColor,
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
            doughnutChartInstance = new Chart(doughnutCanvas, {
                type: 'doughnut',
                data: {
                    labels: dataCfg.doughnutLabels,
                    datasets: [
                        {
                            data: dataCfg.doughnutData,
                            backgroundColor: dataCfg.doughnutColors,
                            borderWidth: 2,
                            borderColor: initialPalette.doughnutBorder,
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

        // Perbarui warna grafik secara langsung saat tema berubah tanpa reload
        window.addEventListener('catatan-ojol-theme-change', function (evt) {
            var isDark = !!(evt && evt.detail && evt.detail.isDark);
            var pal = getChartPalette(isDark);

            if (barChartInstance) {
                if (barChartInstance.options.plugins && barChartInstance.options.plugins.legend && barChartInstance.options.plugins.legend.labels) {
                    barChartInstance.options.plugins.legend.labels.color = pal.legendColor;
                }
                if (barChartInstance.options.scales && barChartInstance.options.scales.x && barChartInstance.options.scales.x.ticks) {
                    barChartInstance.options.scales.x.ticks.color = pal.tickColor;
                }
                if (barChartInstance.options.scales && barChartInstance.options.scales.y) {
                    if (barChartInstance.options.scales.y.ticks) {
                        barChartInstance.options.scales.y.ticks.color = pal.tickColor;
                    }
                    if (barChartInstance.options.scales.y.grid) {
                        barChartInstance.options.scales.y.grid.color = pal.gridColor;
                    }
                }
                barChartInstance.update();
            }

            if (doughnutChartInstance && doughnutChartInstance.data && doughnutChartInstance.data.datasets && doughnutChartInstance.data.datasets[0]) {
                doughnutChartInstance.data.datasets[0].borderColor = pal.doughnutBorder;
                doughnutChartInstance.update();
            }
        });
    })();
</script>

<!-- jsPDF & jsPDF-AutoTable CDN untuk Unduh Laporan PDF -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
<script>
    (function () {
        var btnPdf = document.getElementById('btn-unduh-pdf');
        if (!btnPdf) return;

        var pdfData = <?= $pdfPayloadJson ?>;

        function formatRupiahPdf(angka) {
            var val = Number(angka) || 0;
            var prefix = val < 0 ? '-Rp ' : 'Rp ';
            return prefix + Math.abs(Math.round(val)).toLocaleString('id-ID');
        }

        btnPdf.addEventListener('click', function () {
            if (!window.jspdf || !window.jspdf.jsPDF) {
                alert('Gagal memuat library PDF. Pastikan koneksi internet aktif lalu coba lagi.');
                return;
            }

            const { jsPDF } = window.jspdf;
            var doc = new jsPDF({
                orientation: 'portrait',
                unit: 'mm',
                format: 'a4'
            });

            var pageWidth = doc.internal.pageSize.getWidth();
            var marginX = 14;

            // Header Laporan
            doc.setFillColor(22, 163, 74);
            doc.rect(0, 0, pageWidth, 6, 'F');

            doc.setFont('helvetica', 'bold');
            doc.setFontSize(15);
            doc.setTextColor(22, 163, 74);
            doc.text('LAPORAN KEUANGAN - CATATAN OJOL', marginX, 18);

            doc.setDrawColor(229, 231, 235);
            doc.setLineWidth(0.4);
            doc.line(marginX, 22, pageWidth - marginX, 22);

            // Informasi Driver & Periode
            doc.setFontSize(10);
            doc.setTextColor(55, 65, 81);

            doc.setFont('helvetica', 'bold');
            doc.text('Nama Driver', marginX, 29);
            doc.text('Periode', marginX, 35);
            doc.text('Tanggal Cetak', marginX, 41);

            doc.setFont('helvetica', 'normal');
            doc.text(': ' + String(pdfData.namaDriver || '-'), marginX + 30, 29);
            doc.text(': ' + String(pdfData.periodeLabel || '-'), marginX + 30, 35);
            doc.text(': ' + String(pdfData.tanggalCetak || '-'), marginX + 30, 41);

            // Bagian 1: Tabel Ringkasan Keuangan
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(11);
            doc.setTextColor(17, 24, 39);
            doc.text('Ringkasan Keuangan', marginX, 51);

            var r = pdfData.ringkasan || {};
            var p = pdfData.performa || {};
            var bersihPerJamText = (p.bersihPerJam !== null && p.bersihPerJam !== undefined)
                ? formatRupiahPdf(p.bersihPerJam)
                : '-';

            var summaryBody = [
                ['Total Pemasukan', formatRupiahPdf(r.totalPemasukan)],
                ['Total Pengeluaran', formatRupiahPdf(r.totalPengeluaran)],
                ['Pendapatan Bersih (Masuk - Keluar)', formatRupiahPdf(r.pendapatanBersih)],
                ['Kas Tunai Bersih', formatRupiahPdf(r.kasTunaiBersih)],
                ['Saldo Non-Tunai Bersih', formatRupiahPdf(r.saldoNonTunaiBersih)],
                ['Total Jam On-Bid & Order', String(p.jamDanOrder || '-')],
                ['Rata-rata Bersih / Jam', bersihPerJamText],
                ['Platform Teratas', String(p.platformTeratas || '-')]
            ];

            doc.autoTable({
                startY: 54,
                margin: { left: marginX, right: marginX },
                head: [['Keterangan', 'Nominal']],
                body: summaryBody,
                theme: 'grid',
                headStyles: {
                    fillColor: [22, 163, 74],
                    textColor: [255, 255, 255],
                    fontStyle: 'bold',
                    fontSize: 9.5
                },
                styles: {
                    font: 'helvetica',
                    fontSize: 9.5,
                    cellPadding: 3,
                    textColor: [31, 41, 55]
                },
                columnStyles: {
                    0: { cellWidth: 118 },
                    1: { halign: 'right', fontStyle: 'bold' }
                },
                didParseCell: function (hookData) {
                    if (hookData.section === 'body' && hookData.row.index === 2) {
                        hookData.cell.styles.fillColor = [240, 253, 244];
                        hookData.cell.styles.fontStyle = 'bold';
                    }
                }
            });

            // Bagian 2: Tabel Rincian Transaksi
            var nextY = (doc.lastAutoTable ? doc.lastAutoTable.finalY : 100) + 10;
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(11);
            doc.setTextColor(17, 24, 39);
            doc.text('Rincian Transaksi', marginX, nextY);

            var trxRows = [];
            if (Array.isArray(pdfData.transaksi) && pdfData.transaksi.length > 0) {
                pdfData.transaksi.forEach(function (item, idx) {
                    var tanda = item.isPemasukan ? '+' : '-';
                    trxRows.push([
                        String(idx + 1),
                        String(item.tanggal || '-'),
                        String(item.kategori || '-'),
                        String(item.jenis || '-'),
                        String(item.metode || '-'),
                        String(item.catatan || '-'),
                        tanda + formatRupiahPdf(item.nominal)
                    ]);
                });
            } else {
                trxRows.push([
                    {
                        content: 'Belum ada catatan transaksi pada periode ini',
                        colSpan: 7,
                        styles: {
                            halign: 'center',
                            fontStyle: 'italic',
                            textColor: [107, 114, 128]
                        }
                    }
                ]);
            }

            doc.autoTable({
                startY: nextY + 3,
                margin: { left: marginX, right: marginX, bottom: 18 },
                head: [['No', 'Tanggal', 'Kategori', 'Jenis', 'Metode', 'Catatan', 'Nominal']],
                body: trxRows,
                theme: 'striped',
                headStyles: {
                    fillColor: [31, 41, 55],
                    textColor: [255, 255, 255],
                    fontStyle: 'bold',
                    fontSize: 8.5
                },
                styles: {
                    font: 'helvetica',
                    fontSize: 8.5,
                    cellPadding: 2.5,
                    overflow: 'linebreak',
                    textColor: [31, 41, 55]
                },
                columnStyles: {
                    0: { cellWidth: 10, halign: 'center' },
                    1: { cellWidth: 23 },
                    2: { cellWidth: 28 },
                    3: { cellWidth: 22 },
                    4: { cellWidth: 20 },
                    5: { cellWidth: 47 },
                    6: { cellWidth: 32, halign: 'right', fontStyle: 'bold' }
                },
                didParseCell: function (hookData) {
                    if (
                        hookData.section === 'body' &&
                        hookData.column.index === 6 &&
                        Array.isArray(pdfData.transaksi) &&
                        pdfData.transaksi[hookData.row.index]
                    ) {
                        var isMasuk = pdfData.transaksi[hookData.row.index].isPemasukan;
                        hookData.cell.styles.textColor = isMasuk ? [22, 163, 74] : [220, 38, 38];
                    }
                },
                didDrawPage: function (pageData) {
                    var pageHeight = doc.internal.pageSize.getHeight();
                    doc.setFont('helvetica', 'normal');
                    doc.setFontSize(8);
                    doc.setTextColor(156, 163, 175);
                    doc.text('Dicetak dari aplikasi CATATAN OJOL', marginX, pageHeight - 8);
                    doc.text('Halaman ' + pageData.pageNumber, pageWidth - marginX, pageHeight - 8, { align: 'right' });
                }
            });

            doc.save(String(pdfData.namaFile || 'Rekap_Catatan_Ojol.pdf'));
        });
    })();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/komponen/bottom_nav.php'; ?>
