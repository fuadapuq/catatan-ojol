<?php
require_once __DIR__ . '/auth/cek_login.php';
require_role(['driver']);

// Generate CSRF token jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ambil dan hapus flash message jika ada
$flashError = '';
if (!empty($_SESSION['flash_error'])) {
    $flashError = (string) $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

$flashSuccess = '';
if (!empty($_SESSION['flash_success'])) {
    $flashSuccess = (string) $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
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

$defaultCategoryId = !empty($kategoriPemasukan) ? (int) $kategoriPemasukan[0]['id'] : 0;
$hariIni           = date('Y-m-d');

$page_title = 'Catat Transaksi';
require_once __DIR__ . '/komponen/header.php';
?>

<!-- Header Catat -->
<header class="bg-gradient-to-br from-green-600 to-emerald-700 text-white px-5 pt-6 pb-14 rounded-b-3xl">
    <h1 class="text-xl font-bold tracking-tight">Catat Transaksi</h1>
    <p class="text-xs text-green-100 mt-0.5">Input cepat pemasukan atau pengeluaran harian</p>
</header>

<main class="px-4 -mt-9 space-y-4">
    <!-- Flash Messages -->
    <?php if ($flashError !== ''): ?>
        <div class="rounded-xl bg-red-50 border border-red-200 p-3.5 text-sm text-red-700 flex items-start gap-2.5 shadow-sm" role="alert">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><?= e($flashError) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($flashSuccess !== ''): ?>
        <div class="rounded-xl bg-green-50 border border-green-200 p-3.5 text-sm text-green-800 flex items-start gap-2.5 shadow-sm" role="status">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-green-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><?= e($flashSuccess) ?></span>
        </div>
    <?php endif; ?>

    <!-- Kartu Scan Struk Otomatis (AI) -->
    <section class="bg-white rounded-2xl shadow-md border border-gray-100 p-4 space-y-3">
        <input type="file" id="input-struk" accept="image/*" class="hidden">
        <button
            type="button"
            id="btn-scan-struk"
            class="w-full rounded-xl bg-emerald-50/70 hover:bg-green-100 border border-dashed border-emerald-200 px-4 py-3 text-left transition flex items-center justify-between gap-3"
        >
            <div class="flex items-center gap-3 min-w-0">
                <span class="w-10 h-10 rounded-xl bg-green-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                    <svg id="icon-scan-camera" xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" />
                    </svg>
                    <svg id="icon-scan-spinner" xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 animate-spin hidden" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                    </svg>
                </span>
                <div class="min-w-0">
                    <p id="scan-btn-title" class="text-sm font-bold text-emerald-900 truncate">Scan Struk Otomatis (AI)</p>
                    <p id="scan-btn-sub" class="text-xs text-emerald-700 truncate mt-0.5">Foto/unggah struk pengeluaran untuk isi otomatis</p>
                </div>
            </div>
            <span class="text-xs font-bold text-green-700 bg-white border border-green-200 px-2.5 py-1 rounded-lg shrink-0">
                Scan
            </span>
        </button>

        <!-- Notifikasi Hasil Scan Struk -->
        <div id="scan-alert-success" class="hidden rounded-xl bg-green-50 border border-green-200 p-3 text-xs text-green-800 flex items-start gap-2" role="status">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-green-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span id="scan-alert-success-text">Struk berhasil dibaca! Silakan cek kembali angka &amp; kategori sebelum klik Simpan.</span>
        </div>

        <div id="scan-alert-error" class="hidden rounded-xl bg-red-50 border border-red-200 p-3 text-xs text-red-700 flex items-start gap-2" role="alert">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-red-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span id="scan-alert-error-text"></span>
        </div>
    </section>

    <!-- Kartu Form Catat -->
    <section class="bg-white rounded-2xl shadow-md border border-gray-100 p-5">
        <form method="POST" action="proses/simpan_transaksi.php" class="space-y-5" id="form-transaksi">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="category_id" id="category_id" value="<?= e((string) $defaultCategoryId) ?>">
            <input type="hidden" name="metode_pembayaran" id="metode_pembayaran" value="tunai">

            <!-- Tab Pemasukan / Pengeluaran -->
            <div class="grid grid-cols-2 gap-2 p-1.5 bg-gray-100 rounded-2xl" role="tablist">
                <button
                    type="button"
                    role="tab"
                    aria-selected="true"
                    data-tab="pemasukan"
                    id="tab-pemasukan"
                    class="py-3 px-3 rounded-xl text-sm font-bold transition flex items-center justify-center gap-1.5 bg-green-600 text-white shadow-sm"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 4.5l-15 15m0 0h11.25m-11.25 0V8.25" />
                    </svg>
                    <span>Pemasukan</span>
                </button>
                <button
                    type="button"
                    role="tab"
                    aria-selected="false"
                    data-tab="pengeluaran"
                    id="tab-pengeluaran"
                    class="py-3 px-3 rounded-xl text-sm font-bold transition flex items-center justify-center gap-1.5 text-gray-600 hover:text-gray-900"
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
                <div id="group-pemasukan" class="grid grid-cols-2 gap-2.5">
                    <?php foreach ($kategoriPemasukan as $idx => $kat): ?>
                        <?php $isFirst = ($idx === 0); ?>
                        <button
                            type="button"
                            data-category-btn
                            data-jenis="pemasukan"
                            data-id="<?= e((string) $kat['id']) ?>"
                            class="category-btn py-3 px-3.5 rounded-xl border text-sm font-semibold text-left transition flex items-center justify-between gap-2 <?= $isFirst ? 'border-green-600 bg-green-50 text-green-700 ring-2 ring-green-600/20' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>"
                        >
                            <span class="truncate"><?= e($kat['nama_kategori']) ?></span>
                            <span class="cat-dot w-2.5 h-2.5 rounded-full shrink-0 <?= $isFirst ? 'bg-green-600' : 'bg-gray-200' ?>"></span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <!-- Kategori Pengeluaran -->
                <div id="group-pengeluaran" class="grid grid-cols-2 gap-2.5 hidden">
                    <?php foreach ($kategoriPengeluaran as $kat): ?>
                        <button
                            type="button"
                            data-category-btn
                            data-jenis="pengeluaran"
                            data-id="<?= e((string) $kat['id']) ?>"
                            class="category-btn py-3 px-3.5 rounded-xl border text-sm font-semibold text-left transition flex items-center justify-between gap-2 border-gray-200 bg-white text-gray-700 hover:bg-gray-50"
                        >
                            <span class="truncate"><?= e($kat['nama_kategori']) ?></span>
                            <span class="cat-dot w-2.5 h-2.5 rounded-full shrink-0 bg-gray-200"></span>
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
                        min="1"
                        step="1"
                        required
                        inputmode="numeric"
                        placeholder="0"
                        class="w-full rounded-xl border border-gray-300 bg-white pl-12 pr-4 py-3.5 text-2xl font-bold text-gray-900 placeholder-gray-300 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                    >
                </div>
                <!-- Pilihan Cepat Nominal -->
                <div class="grid grid-cols-4 gap-2 mt-2.5">
                    <button type="button" data-quick-nominal="10000" class="py-1.5 px-2 rounded-lg text-xs font-semibold bg-gray-100 hover:bg-green-50 hover:text-green-700 text-gray-700 transition">10rb</button>
                    <button type="button" data-quick-nominal="20000" class="py-1.5 px-2 rounded-lg text-xs font-semibold bg-gray-100 hover:bg-green-50 hover:text-green-700 text-gray-700 transition">20rb</button>
                    <button type="button" data-quick-nominal="50000" class="py-1.5 px-2 rounded-lg text-xs font-semibold bg-gray-100 hover:bg-green-50 hover:text-green-700 text-gray-700 transition">50rb</button>
                    <button type="button" data-quick-nominal="100000" class="py-1.5 px-2 rounded-lg text-xs font-semibold bg-gray-100 hover:bg-green-50 hover:text-green-700 text-gray-700 transition">100rb</button>
                </div>
            </div>

            <!-- Metode Pembayaran -->
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Metode Pembayaran</label>
                <div class="grid grid-cols-2 gap-3">
                    <button
                        type="button"
                        data-metode-btn="tunai"
                        class="metode-btn py-3.5 px-4 rounded-xl border border-green-600 bg-green-50 text-green-700 ring-2 ring-green-600/20 font-semibold text-sm transition flex items-center justify-center gap-2"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>Tunai</span>
                    </button>

                    <button
                        type="button"
                        data-metode-btn="non_tunai"
                        class="metode-btn py-3.5 px-4 rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 font-semibold text-sm transition flex items-center justify-center gap-2"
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
                    value="<?= e($hariIni) ?>"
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
                    maxlength="255"
                    placeholder="Contoh: Orderan stasiun / Tip tunai"
                    class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                >
            </div>

            <!-- Tombol Simpan -->
            <button
                type="submit"
                id="btn-submit"
                class="w-full rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white font-bold text-base py-4 px-4 shadow-sm transition"
            >
                Simpan Catatan
            </button>
        </form>
    </section>
</main>

<script>
    (function () {
        var tabPemasukan    = document.getElementById('tab-pemasukan');
        var tabPengeluaran  = document.getElementById('tab-pengeluaran');
        var groupPemasukan  = document.getElementById('group-pemasukan');
        var groupPengeluaran = document.getElementById('group-pengeluaran');
        var inputCategoryId = document.getElementById('category_id');
        var inputMetode     = document.getElementById('metode_pembayaran');
        var inputNominal    = document.getElementById('nominal');
        var inputTanggal    = document.getElementById('tanggal');
        var inputCatatan    = document.getElementById('catatan');
        var inputCsrf       = document.querySelector('#form-transaksi input[name="csrf_token"]');
        var btnSubmit       = document.getElementById('btn-submit');

        function selectMetode(val) {
            var metodeVal = (val === 'non_tunai') ? 'non_tunai' : 'tunai';
            inputMetode.value = metodeVal;

            document.querySelectorAll('[data-metode-btn]').forEach(function (item) {
                if (item.getAttribute('data-metode-btn') === metodeVal) {
                    item.className = 'metode-btn py-3.5 px-4 rounded-xl border border-green-600 bg-green-50 text-green-700 ring-2 ring-green-600/20 font-semibold text-sm transition flex items-center justify-center gap-2';
                } else {
                    item.className = 'metode-btn py-3.5 px-4 rounded-xl border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 font-semibold text-sm transition flex items-center justify-center gap-2';
                }
            });
        }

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
                selectMetode(btn.getAttribute('data-metode-btn'));
            });
        });

        document.querySelectorAll('[data-quick-nominal]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (inputNominal) {
                    inputNominal.value = btn.getAttribute('data-quick-nominal');
                }
            });
        });

        // =========================================================
        // FITUR SCAN STRUK OTOMATIS (AI) + KOMPRESI CANVAS
        // =========================================================
        var btnScan           = document.getElementById('btn-scan-struk');
        var inputStruk        = document.getElementById('input-struk');
        var iconCamera        = document.getElementById('icon-scan-camera');
        var iconSpinner       = document.getElementById('icon-scan-spinner');
        var scanBtnTitle      = document.getElementById('scan-btn-title');
        var scanBtnSub        = document.getElementById('scan-btn-sub');
        var alertSuccessBox   = document.getElementById('scan-alert-success');
        var alertErrorBox     = document.getElementById('scan-alert-error');
        var alertErrorText    = document.getElementById('scan-alert-error-text');

        function setScanLoading(isLoading) {
            if (!btnScan) return;
            btnScan.disabled = isLoading;
            btnScan.classList.toggle('opacity-70', isLoading);
            btnScan.classList.toggle('cursor-wait', isLoading);

            if (iconCamera) iconCamera.classList.toggle('hidden', isLoading);
            if (iconSpinner) iconSpinner.classList.toggle('hidden', !isLoading);
            if (scanBtnTitle) scanBtnTitle.textContent = isLoading ? 'Membaca struk...' : 'Scan Struk Otomatis (AI)';
            if (scanBtnSub) scanBtnSub.textContent = isLoading
                ? 'Sedang menganalisis foto struk dengan Gemini AI'
                : 'Foto/unggah struk pengeluaran untuk isi otomatis';
        }

        function hideScanAlerts() {
            if (alertSuccessBox) alertSuccessBox.classList.add('hidden');
            if (alertErrorBox) alertErrorBox.classList.add('hidden');
        }

        function showScanError(msg) {
            hideScanAlerts();
            if (alertErrorText) alertErrorText.textContent = msg;
            if (alertErrorBox) alertErrorBox.classList.remove('hidden');
        }

        function showScanSuccess() {
            hideScanAlerts();
            if (alertSuccessBox) alertSuccessBox.classList.remove('hidden');
        }

        function compressImageFile(file, maxDim, quality) {
            return new Promise(function (resolve, reject) {
                var objectUrl = URL.createObjectURL(file);
                var img = new Image();

                img.onload = function () {
                    URL.revokeObjectURL(objectUrl);

                    var width  = img.naturalWidth || img.width;
                    var height = img.naturalHeight || img.height;

                    if (width > maxDim || height > maxDim) {
                        if (width >= height) {
                            height = Math.round((height * maxDim) / width);
                            width  = maxDim;
                        } else {
                            width  = Math.round((width * maxDim) / height);
                            height = maxDim;
                        }
                    }

                    var canvas = document.createElement('canvas');
                    canvas.width  = width;
                    canvas.height = height;

                    var ctx = canvas.getContext('2d');
                    if (!ctx) {
                        resolve(file);
                        return;
                    }

                    // Isi latar putih agar gambar PNG transparan tetap terbaca jelas sebagai JPEG
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, width, height);
                    ctx.drawImage(img, 0, 0, width, height);

                    canvas.toBlob(
                        function (blob) {
                            if (blob) {
                                resolve(blob);
                            } else {
                                reject(new Error('Gagal mengompresi gambar struk.'));
                            }
                        },
                        'image/jpeg',
                        quality
                    );
                };

                img.onerror = function () {
                    URL.revokeObjectURL(objectUrl);
                    reject(new Error('File yang dipilih bukan gambar yang valid.'));
                };

                img.src = objectUrl;
            });
        }

        if (btnScan && inputStruk) {
            btnScan.addEventListener('click', function () {
                inputStruk.click();
            });

            inputStruk.addEventListener('change', function () {
                var file = inputStruk.files && inputStruk.files[0];
                if (!file) return;

                if (file.type && file.type.indexOf('image/') !== 0) {
                    showScanError('Mohon pilih file berupa foto atau gambar struk (JPG/PNG/WEBP).');
                    inputStruk.value = '';
                    return;
                }

                hideScanAlerts();
                setScanLoading(true);

                compressImageFile(file, 1024, 0.75)
                    .then(function (compressedBlob) {
                        var formData = new FormData();
                        formData.append('struk', compressedBlob, 'struk.jpg');
                        if (inputCsrf) {
                            formData.append('csrf_token', inputCsrf.value);
                        }

                        return fetch('proses/scan_struk.php', {
                            method: 'POST',
                            body: formData
                        });
                    })
                    .then(function (response) {
                        return response.text().then(function (txt) {
                            var json = null;
                            try {
                                json = JSON.parse(txt);
                            } catch (e) {
                                throw new Error('Respon server tidak valid. Pastikan sesi login Anda masih aktif.');
                            }
                            if (!response.ok || !json || json.status !== 'ok') {
                                throw new Error((json && json.message) ? json.message : 'Gagal membaca struk. Silakan coba lagi.');
                            }
                            return json;
                        });
                    })
                    .then(function (result) {
                        var data = result.data || {};

                        // 1. Pindah otomatis ke tab Pengeluaran
                        switchTab('pengeluaran');

                        // 2. Pilih kartu kategori sesuai category_id
                        if (data.category_id) {
                            var targetCatBtn = groupPengeluaran.querySelector(
                                '[data-category-btn][data-id="' + String(data.category_id) + '"]'
                            );
                            if (targetCatBtn) {
                                selectCategoryButton(targetCatBtn);
                            }
                        }

                        // 3. Isi nominal jika > 0
                        if (inputNominal && Number(data.nominal) > 0) {
                            inputNominal.value = String(Math.round(Number(data.nominal)));
                        }

                        // 4. Pilih metode pembayaran
                        if (data.metode_pembayaran) {
                            selectMetode(data.metode_pembayaran);
                        }

                        // 5. Isi tanggal jika terbaca
                        if (inputTanggal && data.tanggal) {
                            inputTanggal.value = String(data.tanggal);
                        }

                        // 6. Isi catatan jika ada
                        if (inputCatatan && typeof data.catatan === 'string' && data.catatan.trim() !== '') {
                            inputCatatan.value = data.catatan.trim();
                        }

                        showScanSuccess();
                    })
                    .catch(function (err) {
                        showScanError((err && err.message) ? err.message : 'Terjadi kesalahan saat memindai struk.');
                    })
                    .finally(function () {
                        setScanLoading(false);
                        inputStruk.value = '';
                    });
            });
        }
    })();
</script>

<?php require_once __DIR__ . '/komponen/bottom_nav.php'; ?>
