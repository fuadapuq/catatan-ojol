<?php
require_once __DIR__ . '/auth/cek_login.php';

$userId = (int) $_SESSION['user_id'];

// Generate CSRF token jika belum ada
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

// Ambil data akun user terbaru
$stmt = $pdo->prepare('SELECT nama, email, target_harian, created_at FROM users WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $userId]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: auth/logout.php');
    exit;
}

$namaUser     = (string) $user['nama'];
$emailUser    = (string) $user['email'];
$targetHarian = (int) ($user['target_harian'] ?? 150000);

// Sinkronkan nama session
$_SESSION['user_nama'] = $namaUser;

$inisialNama = strtoupper(substr(trim($namaUser), 0, 1));
if ($inisialNama === '') {
    $inisialNama = 'D';
}

$page_title = 'Profil';
require_once __DIR__ . '/komponen/header.php';
?>

<!-- Header Profil -->
<header class="bg-gradient-to-br from-green-600 to-emerald-700 text-white px-5 pt-6 pb-14 rounded-b-3xl">
    <h1 class="text-xl font-bold tracking-tight">Profil Driver</h1>
    <p class="text-xs text-green-100 mt-0.5">Kelola info akun, target harian, dan keamanan password</p>
</header>

<main class="px-4 -mt-9 space-y-4">
    <!-- Info Akun Card -->
    <section class="bg-white rounded-2xl shadow-md border border-gray-100 p-5">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-green-600 text-white flex items-center justify-center text-xl font-bold shrink-0 shadow-sm">
                <?= e($inisialNama) ?>
            </div>
            <div class="min-w-0 flex-1">
                <h2 class="text-base font-bold text-gray-900 truncate"><?= e($namaUser) ?></h2>
                <p class="text-xs text-gray-500 truncate"><?= e($emailUser) ?></p>
                <div class="mt-2 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-green-50 border border-green-100 text-xs font-semibold text-green-700">
                    <span>Target Harian:</span>
                    <span><?= e(rupiah($targetHarian)) ?></span>
                </div>
            </div>
        </div>
    </section>

    <!-- Flash Messages -->
    <?php if ($flashSuccess !== ''): ?>
        <div class="rounded-xl bg-green-50 border border-green-200 p-3.5 text-sm text-green-800 flex items-start gap-2.5" role="status">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-green-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><?= e($flashSuccess) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($flashError !== ''): ?>
        <div class="rounded-xl bg-red-50 border border-red-200 p-3.5 text-sm text-red-700 flex items-start gap-2.5" role="alert">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span><?= e($flashError) ?></span>
        </div>
    <?php endif; ?>

    <!-- Form 1: Ubah Nama & Target Harian -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h3 class="text-base font-bold text-gray-900 mb-4">Ubah Nama &amp; Target Harian</h3>

        <form method="POST" action="proses/update_profil.php" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="aksi" value="update_info">

            <div>
                <label for="nama" class="block text-sm font-medium text-gray-700 mb-1.5">Nama Lengkap</label>
                <input
                    type="text"
                    id="nama"
                    name="nama"
                    value="<?= e($namaUser) ?>"
                    required
                    maxlength="100"
                    autocomplete="name"
                    class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                >
            </div>

            <div>
                <label for="target_harian" class="block text-sm font-medium text-gray-700 mb-1.5">Target Pendapatan Harian (Rp)</label>
                <input
                    type="number"
                    id="target_harian"
                    name="target_harian"
                    value="<?= e((string) $targetHarian) ?>"
                    required
                    min="0"
                    step="1000"
                    inputmode="numeric"
                    class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                >
                <!-- Pilihan Cepat Nominal Target -->
                <div class="grid grid-cols-4 gap-2 mt-2.5">
                    <button type="button" data-preset-target="100000" class="py-1.5 px-2 rounded-lg text-xs font-semibold bg-gray-100 hover:bg-green-50 hover:text-green-700 text-gray-700 transition">100rb</button>
                    <button type="button" data-preset-target="150000" class="py-1.5 px-2 rounded-lg text-xs font-semibold bg-gray-100 hover:bg-green-50 hover:text-green-700 text-gray-700 transition">150rb</button>
                    <button type="button" data-preset-target="200000" class="py-1.5 px-2 rounded-lg text-xs font-semibold bg-gray-100 hover:bg-green-50 hover:text-green-700 text-gray-700 transition">200rb</button>
                    <button type="button" data-preset-target="250000" class="py-1.5 px-2 rounded-lg text-xs font-semibold bg-gray-100 hover:bg-green-50 hover:text-green-700 text-gray-700 transition">250rb</button>
                </div>
            </div>

            <button
                type="submit"
                class="w-full rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white font-semibold text-base py-3.5 px-4 shadow-sm transition"
            >
                Simpan Perubahan
            </button>
        </form>
    </section>

    <!-- Form 2: Ganti Password -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h3 class="text-base font-bold text-gray-900 mb-4">Ganti Password</h3>

        <form method="POST" action="proses/update_profil.php" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="aksi" value="update_password">

            <div>
                <label for="password_lama" class="block text-sm font-medium text-gray-700 mb-1.5">Password Lama</label>
                <div class="relative">
                    <input
                        type="password"
                        id="password_lama"
                        name="password_lama"
                        required
                        autocomplete="current-password"
                        placeholder="Masukkan password saat ini"
                        class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 pr-14 text-base text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                    >
                    <button type="button" data-toggle-password="password_lama" class="absolute inset-y-0 right-0 flex items-center px-3.5 text-sm font-medium text-gray-500 hover:text-gray-700">Lihat</button>
                </div>
            </div>

            <div>
                <label for="password_baru" class="block text-sm font-medium text-gray-700 mb-1.5">Password Baru</label>
                <div class="relative">
                    <input
                        type="password"
                        id="password_baru"
                        name="password_baru"
                        required
                        minlength="6"
                        autocomplete="new-password"
                        placeholder="Minimal 6 karakter"
                        class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 pr-14 text-base text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                    >
                    <button type="button" data-toggle-password="password_baru" class="absolute inset-y-0 right-0 flex items-center px-3.5 text-sm font-medium text-gray-500 hover:text-gray-700">Lihat</button>
                </div>
            </div>

            <div>
                <label for="konfirmasi_password" class="block text-sm font-medium text-gray-700 mb-1.5">Konfirmasi Password Baru</label>
                <div class="relative">
                    <input
                        type="password"
                        id="konfirmasi_password"
                        name="konfirmasi_password"
                        required
                        minlength="6"
                        autocomplete="new-password"
                        placeholder="Ulangi password baru"
                        class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 pr-14 text-base text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                    >
                    <button type="button" data-toggle-password="konfirmasi_password" class="absolute inset-y-0 right-0 flex items-center px-3.5 text-sm font-medium text-gray-500 hover:text-gray-700">Lihat</button>
                </div>
            </div>

            <button
                type="submit"
                class="w-full rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white font-semibold text-base py-3.5 px-4 shadow-sm transition"
            >
                Perbarui Password
            </button>
        </form>
    </section>

    <!-- Tombol Logout -->
    <section class="pt-1 pb-2">
        <a
            href="auth/logout.php"
            onclick="return confirm('Yakin ingin keluar dari akun CATATAN OJOL?');"
            class="w-full rounded-xl bg-red-600 hover:bg-red-700 active:bg-red-800 text-white font-semibold text-base py-3.5 px-4 shadow-sm transition flex items-center justify-center gap-2"
        >
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
            </svg>
            <span>Keluar (Logout)</span>
        </a>
    </section>
</main>

<script>
    document.querySelectorAll('[data-preset-target]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById('target_harian');
            if (input) {
                input.value = btn.getAttribute('data-preset-target');
            }
        });
    });

    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.getElementById(btn.getAttribute('data-toggle-password'));
            if (!target) return;
            var isPassword = target.type === 'password';
            target.type = isPassword ? 'text' : 'password';
            btn.textContent = isPassword ? 'Tutup' : 'Lihat';
        });
    });
</script>

<?php require_once __DIR__ . '/komponen/bottom_nav.php'; ?>
