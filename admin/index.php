<?php
require_once __DIR__ . '/../auth/cek_login.php';
require_role(['admin']);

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

// 1. Statistik makro pengguna
$stmtStatUser = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN role = 'driver' THEN 1 ELSE 0 END), 0) AS total_driver,
        COALESCE(SUM(CASE WHEN role = 'driver' AND status = 'aktif' THEN 1 ELSE 0 END), 0) AS driver_aktif,
        COALESCE(SUM(CASE WHEN role = 'pasangan' THEN 1 ELSE 0 END), 0) AS total_pasangan,
        COALESCE(SUM(CASE WHEN status = 'nonaktif' THEN 1 ELSE 0 END), 0) AS total_nonaktif
     FROM users"
);
$stmtStatUser->execute();
$statUser = $stmtStatUser->fetch();

$totalDriver   = (int) ($statUser['total_driver'] ?? 0);
$driverAktif   = (int) ($statUser['driver_aktif'] ?? 0);
$totalPasangan = (int) ($statUser['total_pasangan'] ?? 0);
$totalNonaktif = (int) ($statUser['total_nonaktif'] ?? 0);

// 2. Statistik master kategori
$stmtStatKat = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_kategori,
        COALESCE(SUM(CASE WHEN jenis = 'pemasukan' THEN 1 ELSE 0 END), 0) AS kat_pemasukan,
        COALESCE(SUM(CASE WHEN jenis = 'pengeluaran' THEN 1 ELSE 0 END), 0) AS kat_pengeluaran
     FROM categories"
);
$stmtStatKat->execute();
$statKat = $stmtStatKat->fetch();

$totalKategori  = (int) ($statKat['total_kategori'] ?? 0);
$katPemasukan   = (int) ($statKat['kat_pemasukan'] ?? 0);
$katPengeluaran = (int) ($statKat['kat_pengeluaran'] ?? 0);

// 3. Total catatan transaksi (hanya COUNT(*) makro, tanpa nominal pribadi driver)
$stmtStatTrx = $pdo->prepare('SELECT COUNT(*) AS total_transaksi FROM transactions');
$stmtStatTrx->execute();
$totalTransaksi = (int) (($stmtStatTrx->fetch()['total_transaksi']) ?? 0);

// 4. 5 Pendaftar Terbaru
$stmtTerbaru = $pdo->prepare(
    'SELECT id, nama, email, role, status, created_at
     FROM users
     ORDER BY created_at DESC, id DESC
     LIMIT 5'
);
$stmtTerbaru->execute();
$pendaftarTerbaru = $stmtTerbaru->fetchAll();

$bulanSingkat = [
    1  => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5  => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9  => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];
$formatWaktuId = function (?string $datetime) use ($bulanSingkat): string {
    if (!$datetime) {
        return '-';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $m = (int) date('n', $ts);
    return date('j', $ts) . ' ' . ($bulanSingkat[$m] ?? '') . ' ' . date('Y, H:i', $ts);
};

$page_title = 'Dashboard';
require_once __DIR__ . '/layout_header.php';
?>

<!-- Heading & Pintasan -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-gray-900">Dashboard Admin</h1>
        <p class="text-sm text-gray-500 mt-0.5">Ringkasan makro pengguna, kategori, dan aktivitas pencatatan sistem.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2.5">
        <a href="users.php" class="inline-flex items-center gap-1.5 rounded-xl bg-green-600 hover:bg-green-700 text-white text-sm font-semibold px-4 py-2.5 shadow-sm transition">
            <span>Kelola Pengguna</span>
        </a>
        <a href="categories.php" class="inline-flex items-center gap-1.5 rounded-xl bg-white hover:bg-gray-50 border border-gray-300 text-gray-800 text-sm font-semibold px-4 py-2.5 shadow-sm transition">
            <span>Kelola Kategori</span>
        </a>
    </div>
</div>

<!-- Flash Messages -->
<?php if ($flashSuccess !== ''): ?>
    <div class="rounded-xl bg-green-50 border border-green-200 p-4 text-sm text-green-800 flex items-start gap-2.5" role="status">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-green-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <span><?= e($flashSuccess) ?></span>
    </div>
<?php endif; ?>

<?php if ($flashError !== ''): ?>
    <div class="rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-700 flex items-start gap-2.5" role="alert">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <span><?= e($flashError) ?></span>
    </div>
<?php endif; ?>

<!-- Kartu Statistik Makro -->
<section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
    <!-- 1. Total Driver -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Driver Terdaftar</p>
        <p class="text-3xl font-extrabold text-gray-900 mt-2"><?= e(number_format($totalDriver, 0, ',', '.')) ?></p>
        <p class="text-xs text-green-700 font-medium mt-1.5">
            <?= e(number_format($driverAktif, 0, ',', '.')) ?> akun aktif
        </p>
    </div>

    <!-- 2. Total Pasangan -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Akun Pasangan</p>
        <p class="text-3xl font-extrabold text-indigo-700 mt-2"><?= e(number_format($totalPasangan, 0, ',', '.')) ?></p>
        <p class="text-xs text-gray-500 mt-1.5">Mode Pantau (Read-Only)</p>
    </div>

    <!-- 3. Total Nonaktif -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Akun Nonaktif</p>
        <p class="text-3xl font-extrabold <?= $totalNonaktif > 0 ? 'text-red-600' : 'text-gray-900' ?> mt-2">
            <?= e(number_format($totalNonaktif, 0, ',', '.')) ?>
        </p>
        <p class="text-xs text-gray-500 mt-1.5">Ditangguhkan sementara</p>
    </div>

    <!-- 4. Total Master Kategori -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Master Kategori</p>
        <p class="text-3xl font-extrabold text-gray-900 mt-2"><?= e(number_format($totalKategori, 0, ',', '.')) ?></p>
        <p class="text-xs text-gray-500 mt-1.5">
            <?= e((string) $katPemasukan) ?> masuk &bull; <?= e((string) $katPengeluaran) ?> keluar
        </p>
    </div>

    <!-- 5. Total Catatan Transaksi -->
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Total Catatan</p>
        <p class="text-3xl font-extrabold text-green-700 mt-2"><?= e(number_format($totalTransaksi, 0, ',', '.')) ?></p>
        <p class="text-xs text-gray-500 mt-1.5">Aktivitas transaksi sistem</p>
    </div>
</section>

<!-- Tabel 5 Pendaftar Terbaru -->
<section class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-gray-900">5 Pendaftar Terbaru</h2>
            <p class="text-xs text-gray-500 mt-0.5">Akun yang terakhir bergabung ke CATATAN OJOL</p>
        </div>
        <a href="users.php" class="text-xs font-semibold text-green-600 hover:text-green-700 hover:underline shrink-0">
            Lihat Semua &rarr;
        </a>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-100 text-[11px] font-bold uppercase tracking-wider text-gray-500">
                    <th class="px-5 py-3">Nama</th>
                    <th class="px-5 py-3">Email</th>
                    <th class="px-5 py-3">Peran</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3">Tanggal Daftar</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-sm">
                <?php if (empty($pendaftarTerbaru)): ?>
                    <tr>
                        <td colspan="5" class="px-5 py-8 text-center text-gray-500">Belum ada pengguna terdaftar.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($pendaftarTerbaru as $u): ?>
                        <?php
                        $roleBadgeClass = 'bg-green-50 text-green-700 border-green-200';
                        $roleLabel      = 'Driver';
                        if ($u['role'] === 'admin') {
                            $roleBadgeClass = 'bg-purple-50 text-purple-700 border-purple-200';
                            $roleLabel      = 'Admin';
                        } elseif ($u['role'] === 'pasangan') {
                            $roleBadgeClass = 'bg-indigo-50 text-indigo-700 border-indigo-200';
                            $roleLabel      = 'Pasangan';
                        }
                        $isAktif = ($u['status'] === 'aktif');
                        ?>
                        <tr class="hover:bg-gray-50/70 transition">
                            <td class="px-5 py-3.5 font-semibold text-gray-900 whitespace-nowrap"><?= e($u['nama']) ?></td>
                            <td class="px-5 py-3.5 text-gray-600 whitespace-nowrap"><?= e($u['email']) ?></td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border <?= $roleBadgeClass ?>">
                                    <?= e($roleLabel) ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $isAktif ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                                    <?= $isAktif ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-gray-500 whitespace-nowrap">
                                <?= e($formatWaktuId($u['created_at'])) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/layout_footer.php'; ?>
