<?php
require_once __DIR__ . '/../auth/cek_login.php';
require_role(['admin']);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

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

// Parameter filter GET
$q            = trim((string) ($_GET['q'] ?? ''));
$filterRole   = trim((string) ($_GET['role'] ?? 'semua'));
$filterStatus = trim((string) ($_GET['status'] ?? 'semua'));

if (!in_array($filterRole, ['semua', 'driver', 'pasangan', 'admin'], true)) {
    $filterRole = 'semua';
}
if (!in_array($filterStatus, ['semua', 'aktif', 'nonaktif'], true)) {
    $filterStatus = 'semua';
}

$whereParts = [];
$params     = [];

if ($q !== '') {
    $whereParts[] = '(u.nama LIKE ? OR u.email LIKE ?)';
    $like         = '%' . $q . '%';
    $params[]     = $like;
    $params[]     = $like;
}

if ($filterRole !== 'semua') {
    $whereParts[] = 'u.role = ?';
    $params[]     = $filterRole;
}

if ($filterStatus !== 'semua') {
    $whereParts[] = 'u.status = ?';
    $params[]     = $filterStatus;
}

$whereSql = !empty($whereParts) ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$sqlUsers = "SELECT
                u.id,
                u.nama,
                u.email,
                u.role,
                u.kode_tautan,
                u.linked_driver_id,
                u.status,
                u.created_at,
                d.nama AS linked_driver_nama
             FROM users u
             LEFT JOIN users d ON u.linked_driver_id = d.id
             {$whereSql}
             ORDER BY u.created_at DESC, u.id DESC";

$stmtUsers = $pdo->prepare($sqlUsers);
$stmtUsers->execute($params);
$daftarUsers = $stmtUsers->fetchAll();

$bulanSingkat = [
    1  => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5  => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9  => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];
$formatTanggalId = function (?string $datetime) use ($bulanSingkat): string {
    if (!$datetime) {
        return '-';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $m = (int) date('n', $ts);
    return date('j', $ts) . ' ' . ($bulanSingkat[$m] ?? '') . ' ' . date('Y', $ts);
};

$currentAdminId = (int) $_SESSION['user_id'];
$adaFilterAktif = ($q !== '' || $filterRole !== 'semua' || $filterStatus !== 'semua');

$page_title = 'Manajemen Pengguna';
require_once __DIR__ . '/layout_header.php';
?>

<!-- Heading -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-gray-900">Manajemen Pengguna</h1>
        <p class="text-sm text-gray-500 mt-0.5">Kelola akun driver, pasangan, dan status keaktifan pengguna.</p>
    </div>
    <span class="inline-flex items-center self-start sm:self-auto px-3 py-1 rounded-full text-xs font-semibold bg-white border border-gray-200 text-gray-700 shadow-sm">
        Menampilkan <?= e((string) count($daftarUsers)) ?> pengguna
    </span>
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

<!-- Bar Filter & Pencarian Responsif -->
<section class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
    <form method="GET" action="users.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
        <div class="sm:col-span-2 lg:col-span-5">
            <label for="q" class="block text-xs font-semibold text-gray-600 mb-1">Cari Nama atau Email</label>
            <input
                type="text"
                id="q"
                name="q"
                value="<?= e($q) ?>"
                placeholder="Ketik nama atau email pengguna..."
                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
            >
        </div>

        <div class="lg:col-span-3">
            <label for="role" class="block text-xs font-semibold text-gray-600 mb-1">Filter Peran</label>
            <select
                id="role"
                name="role"
                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
            >
                <option value="semua" <?= $filterRole === 'semua' ? 'selected' : '' ?>>Semua Peran</option>
                <option value="driver" <?= $filterRole === 'driver' ? 'selected' : '' ?>>Driver</option>
                <option value="pasangan" <?= $filterRole === 'pasangan' ? 'selected' : '' ?>>Pasangan</option>
                <option value="admin" <?= $filterRole === 'admin' ? 'selected' : '' ?>>Admin</option>
            </select>
        </div>

        <div class="lg:col-span-2">
            <label for="status" class="block text-xs font-semibold text-gray-600 mb-1">Filter Status</label>
            <select
                id="status"
                name="status"
                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
            >
                <option value="semua" <?= $filterStatus === 'semua' ? 'selected' : '' ?>>Semua Status</option>
                <option value="aktif" <?= $filterStatus === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                <option value="nonaktif" <?= $filterStatus === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>

        <div class="sm:col-span-2 lg:col-span-2 flex items-center gap-2">
            <button
                type="submit"
                class="flex-1 rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white text-sm font-semibold px-4 py-2.5 shadow-sm transition"
            >
                Terapkan
            </button>
            <?php if ($adaFilterAktif): ?>
                <a
                    href="users.php"
                    class="rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold px-3 py-2.5 transition shrink-0"
                >
                    Reset
                </a>
            <?php endif; ?>
        </div>
    </form>
</section>

<!-- Tabel Daftar Pengguna -->
<section class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-100 text-[11px] font-bold uppercase tracking-wider text-gray-500">
                    <th class="px-4 py-3.5 w-12 text-center">No</th>
                    <th class="px-4 py-3.5">Nama &amp; Email</th>
                    <th class="px-4 py-3.5">Peran</th>
                    <th class="px-4 py-3.5">Info Tautan</th>
                    <th class="px-4 py-3.5">Status</th>
                    <th class="px-4 py-3.5">Tanggal Daftar</th>
                    <th class="px-4 py-3.5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-sm">
                <?php if (empty($daftarUsers)): ?>
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-gray-500">
                            Tidak ada pengguna yang sesuai dengan filter pencarian.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($daftarUsers as $idx => $u): ?>
                        <?php
                        $isAdminRow = ($u['role'] === 'admin' || (int) $u['id'] === $currentAdminId);
                        $isAktif    = ($u['status'] === 'aktif');

                        $roleClass = 'bg-green-50 text-green-700 border-green-200';
                        $roleLabel = 'Driver';
                        if ($u['role'] === 'admin') {
                            $roleClass = 'bg-purple-50 text-purple-700 border-purple-200';
                            $roleLabel = 'Admin';
                        } elseif ($u['role'] === 'pasangan') {
                            $roleClass = 'bg-indigo-50 text-indigo-700 border-indigo-200';
                            $roleLabel = 'Pasangan';
                        }
                        ?>
                        <tr class="hover:bg-gray-50/70 transition">
                            <td class="px-4 py-3.5 text-center text-xs font-medium text-gray-500">
                                <?= e((string) ($idx + 1)) ?>
                            </td>
                            <td class="px-4 py-3.5">
                                <p class="font-semibold text-gray-900 whitespace-nowrap"><?= e($u['nama']) ?></p>
                                <p class="text-xs text-gray-500 whitespace-nowrap"><?= e($u['email']) ?></p>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border <?= $roleClass ?>">
                                    <?= e($roleLabel) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-xs">
                                <?php if ($u['role'] === 'driver'): ?>
                                    <?php if (!empty($u['kode_tautan'])): ?>
                                        <span class="inline-block font-mono font-bold px-2.5 py-1 rounded-lg bg-green-50 text-green-700 border border-green-200">
                                            <?= e($u['kode_tautan']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-gray-400">-</span>
                                    <?php endif; ?>
                                <?php elseif ($u['role'] === 'pasangan'): ?>
                                    <?php if (!empty($u['linked_driver_nama'])): ?>
                                        <span class="text-gray-700 font-medium">
                                            Driver: <strong class="text-gray-900"><?= e($u['linked_driver_nama']) ?></strong>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-gray-400">-</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-gray-400">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $isAktif ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                                    <?= $isAktif ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-xs text-gray-500 whitespace-nowrap">
                                <?= e($formatTanggalId($u['created_at'])) ?>
                            </td>
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <?php if ($isAdminRow): ?>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-purple-50 text-purple-700 border border-purple-200">
                                        Akun Admin
                                    </span>
                                <?php elseif ($isAktif): ?>
                                    <form
                                        method="POST"
                                        action="proses_user.php"
                                        class="inline"
                                        onsubmit="return confirm('Yakin ingin menonaktifkan akun ini? Pengguna tidak akan bisa login sementara.');"
                                    >
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="user_id" value="<?= e((string) $u['id']) ?>">
                                        <input type="hidden" name="status_baru" value="nonaktif">
                                        <button
                                            type="submit"
                                            class="rounded-lg bg-red-50 hover:bg-red-100 border border-red-200 text-red-600 text-xs font-semibold px-3 py-1.5 transition"
                                        >
                                            Nonaktifkan
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <form
                                        method="POST"
                                        action="proses_user.php"
                                        class="inline"
                                        onsubmit="return confirm('Aktifkan kembali akun pengguna ini?');"
                                    >
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="user_id" value="<?= e((string) $u['id']) ?>">
                                        <input type="hidden" name="status_baru" value="aktif">
                                        <button
                                            type="submit"
                                            class="rounded-lg bg-green-600 hover:bg-green-700 text-white text-xs font-semibold px-3 py-1.5 shadow-sm transition"
                                        >
                                            Aktifkan
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/layout_footer.php'; ?>
