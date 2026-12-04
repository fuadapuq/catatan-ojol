<?php
require_once __DIR__ . '/auth/cek_login.php';
require_role(['driver']);

// Generate CSRF token jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];
$idRaw  = trim((string) ($_GET['id'] ?? ''));
$trxId  = filter_var($idRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($trxId === false) {
    $_SESSION['flash_error'] = 'Transaksi tidak ditemukan.';
    header('Location: index.php');
    exit;
}

// Ambil data transaksi milik user login (JOIN categories untuk jenis)
$stmtTrx = $pdo->prepare(
    'SELECT
        transactions.id,
        transactions.category_id,
        transactions.metode_pembayaran,
        transactions.nominal,
        transactions.catatan,
        transactions.tanggal,
        categories.jenis
     FROM transactions
     INNER JOIN categories ON transactions.category_id = categories.id
     WHERE transactions.id = ? AND transactions.user_id = ?
     LIMIT 1'
);
$stmtTrx->execute([(int) $trxId, $userId]);
$transaksi = $stmtTrx->fetch();

if (!$transaksi) {
    $_SESSION['flash_error'] = 'Data transaksi tidak ditemukan atau tidak dapat diakses.';
    header('Location: index.php');
    exit;
}

// Ambil dan hapus flash message jika ada
$flashError = '';
if (!empty($_SESSION['flash_error'])) {
    $flashError = (string) $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// Ambil seluruh kategori dan pisahkan menjadi pemasukan & pengeluaran
$stmtKat = $pdo->prepare('SELECT id, nama_kategori, jenis FROM categories ORDER BY id ASC');
$stmtKat->execute();
$semuaKategori = $stmtKat->fetchAll();

$kategoriPemasukan   = [];
$kategoriPengeluaran = [];

foreach ($semuaKategori as $kat) {
    if ($kat['jenis'] === 'pemasukan') {
        $kategoriPemasukan[] = $kat;
    } elseif ($kat['jenis'] === 'pengeluaran') {
        $kategoriPengeluaran[] = $kat;
    }
}

$jenisAktif    = ($transaksi['jenis'] === 'pengeluaran') ? 'pengeluaran' : 'pemasukan';
$isPemasukan   = ($jenisAktif === 'pemasukan');
$selectedKatId = (int) $transaksi['category_id'];
$metodeAktif   = ($transaksi['metode_pembayaran'] === 'non_tunai') ? 'non_tunai' : 'tunai';
$nominalLama   = (int) $transaksi['nominal'];
$tanggalLama   = (string) $transaksi['tanggal'];
$catatanLama   = (string) ($transaksi['catatan'] ?? '');
$backUrl       = file_exists(__DIR__ . '/rekap.php') ? 'rekap.php' : 'index.php';

$page_title = 'Edit Transaksi';
require_once __DIR__ . '/komponen/header.php';
?>

<!-- Header Edit -->
<header class="bg-gradient-to-br from-green-600 to-emerald-700 text-white px-5 pt-6 pb-14 rounded-b-3xl">
    <div class="flex items-center gap-3">
        <a href="<?= e($backUrl) ?>" aria-label="Kembali" class="w-9 h-9 rounded-xl bg-white/20 hover:bg-white/30 flex items-center justify-center transition shrink-0">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
            </svg>
        </a>
        <div>
            <h1 class="text-xl font-bold tracking-tight">Edit Transaksi</h1>
            <p class="text-xs text-green-100 mt-0.5">Perbarui atau hapus catatan transaksi</p>
        </div>
    </div>
</header>

<main class="px-4 -mt-9 space-y-4">
    <!-- Flash Error -->
    <?php if ($flashError !== ''): ?>
        <div class="rounded-xl bg-red-50 border border-red-200 p-3.5 text-sm text-red-700 flex items-start gap-2.5 shadow-sm" role="alert">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><?= e($flashError) ?></span>
        </div>
    <?php endif; ?>

    <!-- Kartu Form Edit -->
    <section class="bg-white rounded-2xl shadow-md border border-gray-100 p-5">
        <form method="POST" action="proses/update_transaksi.php" class="space-y-5" id="form-edit-transaksi">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="id" value="<?= e((string) $transaksi['id']) ?>">
            <input type="hidden" name="category_id" id="category_id" value="<?= e((string) $selectedKatId) ?>">
            <input type="hidden" name="metode_pembayaran" id="metode_pembayaran" value="<?= e($metodeAktif) ?>">

            <!-- Tab Pemasukan / Pengeluaran -->
            <div class="grid grid-cols-2 gap-2 p-1.5 bg-gray-100 rounded-2xl" role="tablist">
                <button
                    type="button"
                    role="tab"
                    aria-selected="<?= $isPemasukan ? 'true' : 'false' ?>"
                    data-tab="pemasukan"
                    id="tab-pemasukan"
                    class="py-3 px-3 rounded-xl text-sm font-bold transition flex items-center justify-center gap-1.5 <?= $isPemasukan ? 'bg-green-600 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900' ?>"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 4.5l-15 15m0 0h11.25m-11.25 0V8.25" />
                    </svg>
                    <span>Pemasukan</span>
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected="<?= !$isPemasukan ? 'true' : 'false' ?>"
                    data-tab="pengeluaran"
                    id="tab-pengeluaran"
                    class="py-3 px-3 rounded-xl text-sm font-bold transition flex items-center justify-center gap-1.5 <?= !$isPemasukan ? 'bg-red-500 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900' ?>"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25" />
                    </svg>
                    <span>Pengeluaran</span>
                </button>
            </div>

            <!-- Pilihan Kategori Cepat -->
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Pilih Kategori</label>

                <!-- Kategori Pemasukan -->
                <div id="group-pemasukan" class="grid grid-cols-2 gap-2.5 <?= $isPemasukan ? '' : 'hidden' ?>">
                    <?php foreach ($kategoriPemasukan as $kat): ?>
                        <?php $isSelected = ($isPemasukan && (int) $kat['id'] === $selectedKatId); ?>
                        <button
                            type="button"
                            data-category-btn
                            data-jenis="pemasukan"
                            data-id="<?= e((string) $kat['id']) ?>"
                            class="category-btn py-3 px-3.5 rounded-xl border text-sm font-semibold text-left transition flex items-center justify-between gap-2 <?= $isSelected ? 'border-green-600 bg-green-50 text-green-700 ring-2 ring-green-600/20' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>"
                        >
                            <span class="truncate"><?= e($kat['nama_kategori']) ?></span>
                            <span class="cat-dot w-2.5 h-2.5 rounded-full shrink-0 <?= $isSelected ? 'bg-green-600' : 'bg-gray-200' ?>"></span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <!-- Kategori Pengeluaran -->
                <div id="group-pengeluaran" class="grid grid-cols-2 gap-2.5 <?= !$isPemasukan ? '' : 'hidden' ?>">
                    <?php foreach ($kategoriPengeluaran as $kat): ?>
                        <?php $isSelected = (!$isPemasukan && (int) $kat['id'] === $selectedKatId); ?>
                        <button
                            type="button"
                            data-category-btn
                            data-jenis="pengeluaran"
                            data-id="<?= e((string) $kat['id']) ?>"
                            class="category-btn py-3 px-3.5 rounded-xl border text-sm font-semibold text-left transition flex items-center justify-between gap-2 <?= $isSelected ? 'border-red-500 bg-red-50 text-red-700 ring-2 ring-red-500/20' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>"
                        >
                            <span class="truncate"><?= e($kat['nama_kategori']) ?></span>
                            <span class="cat-dot w-2.5 h-2.5 rounded-full shrink-0 <?= $isSelected ? 'bg-red-500' : 'bg-gray-200' ?>"></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Nominal -->
            <div>
                <label for="nominal" class="block text-sm font-semibold text-gray-700 mb-2">Nominal</label>
                <div class="relative flex items-center">
                    <span class="absolute left-4 text-lg font-bold text-gray-400 select-none">Rp</span>
                    <input
                        type="number"
                        id="nominal"
                        name="nominal"
                        value="<?= e((string) $nominalLama) ?>"
                        min="1"
                        step="1"
                        required
                        inputmode="numeric"
                        placeholder="0"
                        class="w-full rounded-xl border border-gray-300 bg-white pl-12 pr-4 py-3.5 text-2xl font-bold text-gray-900 placeholder-gray-300 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                    >
                </div>
            </div>

            <!-- Metode Pembayaran -->
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Metode Pembayaran</label>
                <div class="grid grid-cols-2 gap-3">
                    <button
                        type="button"
                        data-metode-btn="tunai"
                        class="metode-btn py-3.5 px-4 rounded-xl border font-semibold text-sm transition flex items-center justify-center gap-2 <?= $metodeAktif === 'tunai' ? 'border-green-600 bg-green-50 text-green-700 ring-2 ring-green-600/20' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>Tunai</span>
                    </button>

                    <button
                        type="button"
                        data-metode-btn="non_tunai"
                        class="metode-btn py-3.5 px-4 rounded-xl border font-semibold text-sm transition flex items-center justify-center gap-2 <?= $metodeAktif === 'non_tunai' ? 'border-green-600 bg-green-50 text-green-700 ring-2 ring-green-600/20' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z" />
                        </svg>
                        <span>Non-Tunai</span>
                    </button>
                </div>
            </div>

            <!-- Tanggal -->
            <div>
                <label for="tanggal" class="block text-sm font-semibold text-gray-700 mb-2">Tanggal</label>
                <input
                    type="date"
                    id="tanggal"
                    name="tanggal"
                    value="<?= e($tanggalLama) ?>"
                    required
                    class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                >
            </div>

            <!-- Catatan Opsional -->
            <div>
                <label for="catatan" class="block text-sm font-semibold text-gray-700 mb-2">
                    Catatan <span class="text-xs font-normal text-gray-400">(Opsional)</span>
                </label>
                <input
                    type="text"
                    id="catatan"
                    name="catatan"
                    value="<?= e($catatanLama) ?>"
                    maxlength="255"
                    placeholder="<?= $isPemasukan ? 'Contoh: Orderan stasiun / Tip tunai' : 'Contoh: Beli es teh / Tambal ban' ?>"
                    class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                >
            </div>

            <!-- Tombol Simpan Perubahan -->
            <button
                type="submit"
                id="btn-submit"
                class="w-full rounded-xl text-white font-bold text-base py-4 px-4 shadow-sm transition <?= $isPemasukan ? 'bg-green-600 hover:bg-green-700 active:bg-green-800' : 'bg-red-500 hover:bg-red-600 active:bg-red-700' ?>"
            >
                Simpan Perubahan
            </button>
        </form>
    </section>

    <!-- Bagian Hapus Transaksi -->
    <section class="bg-white rounded-2xl shadow-sm border border-red-100 p-4">
        <form method="POST" action="proses/hapus_transaksi.php" onsubmit="return confirm('Yakin ingin menghapus catatan ini?');">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="id" value="<?= e((string) $transaksi['id']) ?>">
            <button
                type="submit"
                class="w-full rounded-xl bg-red-50 hover:bg-red-100 active:bg-red-200 border border-red-200 text-red-600 font-semibold text-sm py-3.5 px-4 transition flex items-center justify-center gap-2"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                </svg>
                <span>Hapus Catatan Ini</span>
            </button>
        </form>
    </section>
</main>

<script>
    (function () {
        var tabPemasukan     = document.getElementById('tab-pemasukan');
        var tabPengeluaran   = document.getElementById('tab-pengeluaran');
        var groupPemasukan   = document.getElementById('group-pemasukan');
        var groupPengeluaran = document.getElementById('group-pengeluaran');
        var inputCategoryId  = document.getElementById('category_id');
        var inputMetode      = document.getElementById('metode_pembayaran');
        var inputCatatan     = document.getElementById('catatan');
        var btnSubmit        = document.getElementById('btn-submit');

        function selectCategoryButton(btn) {
            if (!btn) return;
            var jenis = btn.getAttribute('data-jenis');
            var container = jenis === 'pemasukan' ? groupPemasukan : groupPengeluaran;
            var buttons = container.querySelectorAll('[data-category-btn]');

            buttons.forEach(function (item) {
                var dot = item.querySelector('.cat-dot');
                item.className = 'category-btn py-3 px-3.5 rounded-xl border text-sm font-semibold text-left transition flex items-center justify-between gap-2 border-gray-200 bg-white text-gray-700 hover:bg-gray-50';
                if (dot) {
                    dot.className = 'cat-dot w-2.5 h-2.5 rounded-full shrink-0 bg-gray-200';
                }
            });

            var activeDot = btn.querySelector('.cat-dot');
            if (jenis === 'pemasukan') {
                btn.className = 'category-btn py-3 px-3.5 rounded-xl border text-sm font-semibold text-left transition flex items-center justify-between gap-2 border-green-600 bg-green-50 text-green-700 ring-2 ring-green-600/20';
                if (activeDot) {
                    activeDot.className = 'cat-dot w-2.5 h-2.5 rounded-full shrink-0 bg-green-600';
                }
            } else {
                btn.className = 'category-btn py-3 px-3.5 rounded-xl border text-sm font-semibold text-left transition flex items-center justify-between gap-2 border-red-500 bg-red-50 text-red-700 ring-2 ring-red-500/20';
                if (activeDot) {
                    activeDot.className = 'cat-dot w-2.5 h-2.5 rounded-full shrink-0 bg-red-500';
                }
            }

            inputCategoryId.value = btn.getAttribute('data-id');
        }

        function switchTab(jenis) {
            if (jenis === 'pemasukan') {
                tabPemasukan.className = 'py-3 px-3 rounded-xl text-sm font-bold transition flex items-center justify-center gap-1.5 bg-green-600 text-white shadow-sm';
                tabPemasukan.setAttribute('aria-selected', 'true');
                tabPengeluaran.className = 'py-3 px-3 rounded-xl text-sm font-bold transition flex items-center justify-center gap-1.5 text-gray-600 hover:text-gray-900';
                tabPengeluaran.setAttribute('aria-selected', 'false');

                groupPemasukan.classList.remove('hidden');
                groupPengeluaran.classList.add('hidden');

                inputCatatan.placeholder = 'Contoh: Orderan stasiun / Tip tunai';
                btnSubmit.className = 'w-full rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white font-bold text-base py-4 px-4 shadow-sm transition';

                var firstIn = groupPemasukan.querySelector('[data-category-btn]');
                selectCategoryButton(firstIn);
            } else {
                tabPengeluaran.className = 'py-3 px-3 rounded-xl text-sm font-bold transition flex items-center justify-center gap-1.5 bg-red-500 text-white shadow-sm';
                tabPengeluaran.setAttribute('aria-selected', 'true');
                tabPemasukan.className = 'py-3 px-3 rounded-xl text-sm font-bold transition flex items-center justify-center gap-1.5 text-gray-600 hover:text-gray-900';
                tabPemasukan.setAttribute('aria-selected', 'false');

                groupPengeluaran.classList.remove('hidden');
                groupPemasukan.classList.add('hidden');

                inputCatatan.placeholder = 'Contoh: Beli es teh / Tambal ban';
                btnSubmit.className = 'w-full rounded-xl bg-red-500 hover:bg-red-600 active:bg-red-700 text-white font-bold text-base py-4 px-4 shadow-sm transition';

                var firstOut = groupPengeluaran.querySelector('[data-category-btn]');
                selectCategoryButton(firstOut);
            }
        }

        tabPemasukan.addEventListener('click', function () { switchTab('pemasukan'); });
        tabPengeluaran.addEventListener('click', function () { switchTab('pengeluaran'); });

        document.querySelectorAll('[data-category-btn]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                selectCategoryButton(btn);
            });
        });

        document.querySelectorAll('[data-metode-btn]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var val = btn.getAttribute('data-metode-btn');
                inputMetode.value = val;

                document.querySelectorAll('[data-metode-btn]').forEach(function (item) {
                    if (item.getAttribute('data-metode-btn') === val) {
                        item.className = 'metode-btn py-3.5 px-4 rounded-xl border border-green-600 bg-green-50 text-green-700 ring-2 ring-green-600/20 font-semibold text-sm transition flex items-center justify-center gap-2';
                    } else {
                        item.className = 'metode-btn py-3.5 px-4 rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 font-semibold text-sm transition flex items-center justify-center gap-2';
                    }
                });
            });
        });
    })();
</script>

<?php require_once __DIR__ . '/komponen/bottom_nav.php'; ?>
