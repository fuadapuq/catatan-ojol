<?php
require_once __DIR__ . '/auth/cek_login.php';
require_role(['driver', 'pasangan']);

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
$stmt = $pdo->prepare(
    'SELECT nama, email, role, kode_tautan, linked_driver_id, target_harian, created_at
     FROM users
     WHERE id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $userId]);
$user = $stmt->fetch();

if (!$user) {
    header('Location: auth/logout.php');
    exit;
}

$namaUser     = (string) $user['nama'];
$emailUser    = (string) $user['email'];
$roleUser     = (string) $user['role'];
$isPasangan   = ($roleUser === 'pasangan');
$kodeTautan   = (string) ($user['kode_tautan'] ?? '');
$targetHarian = (int) ($user['target_harian'] ?? 150000);

// Sinkronkan session
$_SESSION['user_nama']        = $namaUser;
$_SESSION['user_role']        = $roleUser;
$_SESSION['linked_driver_id'] = $user['linked_driver_id'] !== null ? (int) $user['linked_driver_id'] : null;

// Data khusus role: daftar pasangan tertaut (driver) atau info driver yang dipantau (pasangan)
$daftarPasangan = [];
$driverTertaut  = null;

if (!$isPasangan) {
    $stmtPasangan = $pdo->prepare(
        "SELECT id, nama, email, status
         FROM users
         WHERE linked_driver_id = :driver_id AND role = 'pasangan'
         ORDER BY id ASC"
    );
    $stmtPasangan->execute([':driver_id' => $userId]);
    $daftarPasangan = $stmtPasangan->fetchAll();
} elseif ($user['linked_driver_id'] !== null) {
    $stmtDriver = $pdo->prepare(
        "SELECT id, nama, email, status
         FROM users
         WHERE id = :driver_id AND role = 'driver'
         LIMIT 1"
    );
    $stmtDriver->execute([':driver_id' => (int) $user['linked_driver_id']]);
    $driverTertaut = $stmtDriver->fetch() ?: null;
}

$inisialNama = strtoupper(substr(trim($namaUser), 0, 1));
if ($inisialNama === '') {
    $inisialNama = $isPasangan ? 'P' : 'D';
}

$page_title = 'Profil';
require_once __DIR__ . '/komponen/header.php';
?>

<!-- Header Profil -->
<header class="bg-gradient-to-br from-green-600 to-emerald-700 text-white px-5 pt-6 pb-14 rounded-b-3xl">
    <h1 class="text-xl font-bold tracking-tight"><?= $isPasangan ? 'Profil Pasangan' : 'Profil Driver' ?></h1>
    <p class="text-xs text-green-100 mt-0.5">
        <?= $isPasangan
            ? 'Kelola info akun, status tautan driver, dan keamanan password'
            : 'Kelola info akun, kode tautan, target harian, dan keamanan password' ?>
    </p>
</header>

<main class="px-4 -mt-9 space-y-4">
    <!-- Info Akun Card -->
    <section class="bg-white rounded-2xl shadow-md border border-gray-100 p-5">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl <?= $isPasangan ? 'bg-indigo-600' : 'bg-green-600' ?> text-white flex items-center justify-center text-xl font-bold shrink-0 shadow-sm">
                <?= e($inisialNama) ?>
            </div>
            <div class="min-w-0 flex-1">
                <h2 class="text-base font-bold text-gray-900 truncate"><?= e($namaUser) ?></h2>
                <p class="text-xs text-gray-500 truncate"><?= e($emailUser) ?></p>
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    <?php if ($isPasangan): ?>
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-xs font-semibold text-indigo-700">
                            Pasangan (Mode Pantau)
                        </span>
                    <?php else: ?>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-green-50 border border-green-100 text-xs font-semibold text-green-700">
                            <span>Target Harian:</span>
                            <span><?= e(rupiah($targetHarian)) ?></span>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- Tampilan Aplikasi (Mode Terang / Gelap) -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-4">
        <div class="flex items-center justify-between gap-2 mb-3">
            <div>
                <h3 class="text-sm font-bold text-gray-900">Tampilan Aplikasi</h3>
                <p class="text-xs text-gray-500 mt-0.5">Pilih mode terang atau gelap agar nyaman di mata</p>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-2.5">
            <button
                type="button"
                data-theme-choice="light"
                onclick="window.setCatatanOjolTheme('light')"
                class="py-2.5 px-3 rounded-xl border border-green-600 bg-green-600 text-white text-xs font-bold shadow-sm transition flex items-center justify-center gap-1.5"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                </svg>
                <span>Mode Terang</span>
            </button>
            <button
                type="button"
                data-theme-choice="dark"
                onclick="window.setCatatanOjolTheme('dark')"
                class="py-2.5 px-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100 text-xs font-semibold transition flex items-center justify-center gap-1.5"
            >
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                </svg>
                <span>Mode Gelap</span>
            </button>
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

    <?php if (!$isPasangan): ?>
        <!-- Kartu Khusus Driver: Akses Pantau Pasangan / Istri -->
        <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 space-y-4">
            <div>
                <h3 class="text-base font-bold text-gray-900">Akses Pantau Pasangan / Istri</h3>
                <p class="text-xs text-gray-500 mt-0.5">Bagikan kode ini agar pasangan dapat memantau penghasilan Anda (mode baca saja).</p>
            </div>

            <!-- Kotak Kode Tautan -->
            <div class="rounded-2xl bg-green-50/80 border border-green-200 p-4 text-center">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-green-700">Kode Tautan Driver Anda</p>
                <p id="teks-kode-tautan" class="text-2xl font-mono font-extrabold tracking-widest text-green-800 mt-1 select-all">
                    <?= e($kodeTautan !== '' ? $kodeTautan : '-') ?>
                </p>

                <div class="grid grid-cols-2 gap-2.5 mt-3.5">
                    <button
                        type="button"
                        id="btn-salin-kode"
                        data-kode="<?= e($kodeTautan) ?>"
                        class="rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white font-semibold text-xs py-2.5 px-3 shadow-sm transition flex items-center justify-center gap-1.5"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0013.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 01-.75.75H9a.75.75 0 01-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 011.927-.184" />
                        </svg>
                        <span id="label-salin-kode">Salin Kode</span>
                    </button>

                    <form method="POST" action="proses/update_profil.php" onsubmit="return confirm('Buat kode tautan baru? Pasangan yang sudah tertaut akan tetap terhubung.');">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="aksi" value="regenerate_kode">
                        <button
                            type="submit"
                            class="w-full rounded-xl bg-white hover:bg-gray-50 active:bg-gray-100 border border-green-300 text-green-800 font-semibold text-xs py-2.5 px-3 transition flex items-center justify-center gap-1.5"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                            </svg>
                            <span>Buat Kode Baru</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Daftar Akun Pasangan Tertaut -->
            <div class="pt-1 border-t border-gray-100">
                <div class="flex items-center justify-between mb-2">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-gray-500">Akun Pasangan Tertaut</h4>
                    <span class="text-[11px] font-semibold text-gray-500 bg-gray-100 px-2 py-0.5 rounded-full">
                        <?= e((string) count($daftarPasangan)) ?> Akun
                    </span>
                </div>

                <?php if (empty($daftarPasangan)): ?>
                    <p class="text-xs text-gray-500 py-2">Belum ada akun pasangan yang tertaut ke akun Anda.</p>
                <?php else: ?>
                    <ul class="divide-y divide-gray-100">
                        <?php foreach ($daftarPasangan as $psg): ?>
                            <li class="py-2.5 first:pt-1 last:pb-0 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900 truncate"><?= e($psg['nama']) ?></p>
                                    <p class="text-xs text-gray-500 truncate"><?= e($psg['email']) ?></p>
                                </div>
                                <form method="POST" action="proses/update_profil.php" onsubmit="return confirm('Yakin ingin memutuskan tautan akun pasangan ini?');" class="shrink-0">
                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="aksi" value="putus_tautan">
                                    <input type="hidden" name="pasangan_id" value="<?= e((string) $psg['id']) ?>">
                                    <button
                                        type="submit"
                                        class="rounded-lg bg-red-50 hover:bg-red-100 border border-red-200 text-red-600 text-xs font-semibold px-2.5 py-1.5 transition"
                                    >
                                        Putuskan Tautan
                                    </button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    <?php else: ?>
        <!-- Kartu Khusus Pasangan: Status Tautan Driver -->
        <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-base font-bold text-gray-900">Status Tautan Driver</h3>
                <?php if ($driverTertaut !== null): ?>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                        Tertaut
                    </span>
                <?php else: ?>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                        Belum Tertaut
                    </span>
                <?php endif; ?>
            </div>

            <?php if ($driverTertaut !== null): ?>
                <div class="rounded-xl bg-green-50/70 border border-green-200 p-4">
                    <p class="text-xs font-medium text-green-700">Sedang memantau akun Driver:</p>
                    <p class="text-base font-bold text-gray-900 mt-1"><?= e($driverTertaut['nama']) ?></p>
                    <p class="text-xs text-gray-600 mt-0.5"><?= e($driverTertaut['email']) ?></p>
                </div>
            <?php else: ?>
                <p class="text-xs text-gray-600 leading-relaxed">
                    Akun Anda belum terhubung ke Driver Ojol. Masukkan <strong>Kode Tautan Driver</strong> untuk mulai memantau ringkasan dan rekap penghasilan.
                </p>
                <form method="POST" action="proses/update_profil.php" class="space-y-3 pt-1">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="aksi" value="tautkan_driver">

                    <div>
                        <label for="kode_tautan" class="block text-sm font-medium text-gray-700 mb-1.5">Kode Tautan Driver</label>
                        <input
                            type="text"
                            id="kode_tautan"
                            name="kode_tautan"
                            required
                            maxlength="12"
                            placeholder="Contoh: OJOL-4829"
                            class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-mono uppercase tracking-wider text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                        >
                    </div>

                    <button
                        type="submit"
                        class="w-full rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white font-semibold text-base py-3.5 px-4 shadow-sm transition"
                    >
                        Hubungkan ke Driver
                    </button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- Form 1: Ubah Nama (& Target Harian khusus Driver) -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
        <h3 class="text-base font-bold text-gray-900 mb-4">
            <?= $isPasangan ? 'Ubah Nama Lengkap' : 'Ubah Nama &amp; Target Harian' ?>
        </h3>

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

            <?php if (!$isPasangan): ?>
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
            <?php endif; ?>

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
    (function () {
        var btnSalin   = document.getElementById('btn-salin-kode');
        var labelSalin = document.getElementById('label-salin-kode');

        if (btnSalin) {
            btnSalin.addEventListener('click', function () {
                var kode = btnSalin.getAttribute('data-kode') || '';
                if (!kode) return;

                function tandaiTersalin() {
                    if (!labelSalin) return;
                    labelSalin.textContent = 'Tersalin!';
                    setTimeout(function () {
                        labelSalin.textContent = 'Salin Kode';
                    }, 2000);
                }

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(kode).then(tandaiTersalin).catch(function () {
                        fallbackCopy(kode, tandaiTersalin);
                    });
                } else {
                    fallbackCopy(kode, tandaiTersalin);
                }
            });
        }

        function fallbackCopy(text, onSuccess) {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            try {
                document.execCommand('copy');
                onSuccess();
            } catch (e) {
                alert('Kode Tautan Anda: ' + text);
            }
            document.body.removeChild(ta);
        }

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
    })();
</script>

<?php require_once __DIR__ . '/komponen/bottom_nav.php'; ?>
