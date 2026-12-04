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

// Cek apakah sedang dalam mode Edit (?edit=<id>)
$editKategori = null;
if (isset($_GET['edit'])) {
    $editId = filter_var(trim((string) $_GET['edit']), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($editId !== false) {
        $stmtEdit = $pdo->prepare('SELECT id, nama_kategori, jenis FROM categories WHERE id = ? LIMIT 1');
        $stmtEdit->execute([(int) $editId]);
        $editKategori = $stmtEdit->fetch() ?: null;
    }
}

$isEditMode   = ($editKategori !== null);
$formNama     = $isEditMode ? (string) $editKategori['nama_kategori'] : '';
$formJenis    = $isEditMode ? (string) $editKategori['jenis'] : 'pemasukan';
$formEditId   = $isEditMode ? (int) $editKategori['id'] : 0;

// Ambil seluruh kategori beserta jumlah pemakaian pada transaksi (patuh ONLY_FULL_GROUP_BY)
$stmtKat = $pdo->prepare(
    'SELECT
        c.id,
        c.nama_kategori,
        c.jenis,
        COUNT(t.id) AS jumlah_dipakai
     FROM categories c
     LEFT JOIN transactions t ON t.category_id = c.id
     GROUP BY c.id, c.nama_kategori, c.jenis
     ORDER BY c.jenis ASC, c.nama_kategori ASC'
);
$stmtKat->execute();
$daftarKategori = $stmtKat->fetchAll();

$page_title = 'Manajemen Kategori';
require_once __DIR__ . '/layout_header.php';
?>

<!-- Heading -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-gray-900">Manajemen Master Kategori</h1>
        <p class="text-sm text-gray-500 mt-0.5">Kelola daftar kategori pemasukan dan pengeluaran untuk seluruh driver.</p>
    </div>
    <span class="inline-flex items-center self-start sm:self-auto px-3 py-1 rounded-full text-xs font-semibold bg-white border border-gray-200 text-gray-700 shadow-sm">
        Total <?= e((string) count($daftarKategori)) ?> kategori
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

<!-- Form Tambah / Edit Kategori -->
<section class="bg-white rounded-2xl border <?= $isEditMode ? 'border-green-300 ring-2 ring-green-600/10' : 'border-gray-100' ?> shadow-sm p-5">
    <div class="flex items-center justify-between gap-2 mb-4">
        <h2 class="text-base font-bold text-gray-900">
            <?= $isEditMode ? 'Edit Kategori' : 'Tambah Kategori Baru' ?>
        </h2>
        <?php if ($isEditMode): ?>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-green-50 text-green-700 border border-green-200">
                Mode Edit
            </span>
        <?php endif; ?>
    </div>

    <form method="POST" action="proses_kategori.php" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="aksi" value="<?= $isEditMode ? 'edit' : 'tambah' ?>">
        <?php if ($isEditMode): ?>
            <input type="hidden" name="id" value="<?= e((string) $formEditId) ?>">
        <?php endif; ?>

        <div class="md:col-span-5">
            <label for="nama_kategori" class="block text-xs font-semibold text-gray-600 mb-1">Nama Kategori</label>
            <input
                type="text"
                id="nama_kategori"
                name="nama_kategori"
                value="<?= e($formNama) ?>"
                required
                maxlength="50"
                placeholder="Contoh: InDrive / Cuci Motor"
                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
            >
        </div>

        <div class="md:col-span-4">
            <label for="jenis" class="block text-xs font-semibold text-gray-600 mb-1">Jenis Kategori</label>
            <select
                id="jenis"
                name="jenis"
                required
                class="w-full rounded-xl border border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
            >
                <option value="pemasukan" <?= $formJenis === 'pemasukan' ? 'selected' : '' ?>>Pemasukan</option>
                <option value="pengeluaran" <?= $formJenis === 'pengeluaran' ? 'selected' : '' ?>>Pengeluaran</option>
            </select>
        </div>

        <div class="md:col-span-3 flex items-center gap-2">
            <button
                type="submit"
                class="flex-1 rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white text-sm font-semibold px-4 py-2.5 shadow-sm transition"
            >
                <?= $isEditMode ? 'Simpan Perubahan' : 'Tambah Kategori' ?>
            </button>
            <?php if ($isEditMode): ?>
                <a
                    href="categories.php"
                    class="rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold px-3.5 py-2.5 transition shrink-0"
                >
                    Batal
                </a>
            <?php endif; ?>
        </div>
    </form>
</section>

<!-- Tabel Daftar Kategori -->
<section class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-100 text-[11px] font-bold uppercase tracking-wider text-gray-500">
                    <th class="px-4 py-3.5 w-12 text-center">No</th>
                    <th class="px-4 py-3.5">Nama Kategori</th>
                    <th class="px-4 py-3.5">Jenis</th>
                    <th class="px-4 py-3.5">Jumlah Dipakai</th>
                    <th class="px-4 py-3.5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-sm">
                <?php if (empty($daftarKategori)): ?>
                    <tr>
                        <td colspan="5" class="px-5 py-10 text-center text-gray-500">
                            Belum ada data kategori.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($daftarKategori as $idx => $kat): ?>
                        <?php
                        $isPemasukan   = ($kat['jenis'] === 'pemasukan');
                        $jumlahDipakai = (int) $kat['jumlah_dipakai'];
                        $sedangDiedit  = ($isEditMode && (int) $kat['id'] === $formEditId);
                        ?>
                        <tr class="<?= $sedangDiedit ? 'bg-green-50/60' : 'hover:bg-gray-50/70' ?> transition">
                            <td class="px-4 py-3.5 text-center text-xs font-medium text-gray-500">
                                <?= e((string) ($idx + 1)) ?>
                            </td>
                            <td class="px-4 py-3.5 font-semibold text-gray-900 whitespace-nowrap">
                                <?= e($kat['nama_kategori']) ?>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $isPemasukan ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' ?>">
                                    <?= $isPemasukan ? 'Pemasukan' : 'Pengeluaran' ?>
                                </span>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-xs font-semibold <?= $jumlahDipakai > 0 ? 'bg-gray-100 text-gray-800' : 'bg-gray-50 text-gray-400' ?>">
                                    <?= e(number_format($jumlahDipakai, 0, ',', '.')) ?> transaksi
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <a
                                        href="categories.php?edit=<?= e((string) $kat['id']) ?>"
                                        class="rounded-lg bg-green-50 hover:bg-green-100 border border-green-200 text-green-700 text-xs font-semibold px-3 py-1.5 transition"
                                    >
                                        Edit
                                    </a>

                                    <?php if ($jumlahDipakai > 0): ?>
                                        <button
                                            type="button"
                                            disabled
                                            title="Kategori tidak dapat dihapus karena masih digunakan pada data transaksi"
                                            class="rounded-lg bg-gray-100 border border-gray-200 text-gray-400 text-xs font-semibold px-3 py-1.5 cursor-not-allowed"
                                        >
                                            Dipakai
                                        </button>
                                    <?php else: ?>
                                        <form
                                            method="POST"
                                            action="proses_kategori.php"
                                            class="inline"
                                            onsubmit="return confirm('Yakin ingin menghapus kategori ini?');"
                                        >
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="aksi" value="hapus">
                                            <input type="hidden" name="id" value="<?= e((string) $kat['id']) ?>">
                                            <button
                                                type="submit"
                                                class="rounded-lg bg-red-50 hover:bg-red-100 border border-red-200 text-red-600 text-xs font-semibold px-3 py-1.5 transition"
                                            >
                                                Hapus
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/layout_footer.php'; ?>
