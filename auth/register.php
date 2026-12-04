<?php
require_once __DIR__ . '/../config/koneksi.php';

// Jika sudah login, arahkan sesuai role
if (!empty($_SESSION['user_id'])) {
    $roleAktif = (string) ($_SESSION['user_role'] ?? 'driver');
    $redirectSudahLogin = ($roleAktif === 'admin') ? '../admin/index.php' : '../index.php';
    header('Location: ' . $redirectSudahLogin);
    exit;
}

// Generate CSRF token jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Generate kode tautan unik berformat OJOL-XXXX untuk driver baru.
 */
function generate_driver_kode_tautan(PDO $pdo): string
{
    $chars   = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $maxIdx  = strlen($chars) - 1;
    $stmtCek = $pdo->prepare('SELECT id FROM users WHERE kode_tautan = ? LIMIT 1');

    for ($attempt = 0; $attempt < 50; $attempt++) {
        $suffix = '';
        for ($i = 0; $i < 4; $i++) {
            $suffix .= $chars[random_int(0, $maxIdx)];
        }
        $kode = 'OJOL-' . $suffix;

        $stmtCek->execute([$kode]);
        if (!$stmtCek->fetch()) {
            return $kode;
        }
    }

    throw new RuntimeException('Gagal menghasilkan kode tautan unik.');
}

$errors          = [];
$nama            = '';
$email           = '';
$role            = 'driver';
$kodeTautanInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken          = $_POST['csrf_token'] ?? '';
    $role               = trim((string) ($_POST['role'] ?? 'driver'));
    $nama               = trim((string) ($_POST['nama'] ?? ''));
    $email              = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password           = (string) ($_POST['password'] ?? '');
    $konfirmasiPassword = (string) ($_POST['konfirmasi_password'] ?? '');
    $kodeTautanInput    = strtoupper(trim((string) ($_POST['kode_tautan'] ?? '')));

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $errors[] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        // Validasi role secara ketat: hanya driver atau pasangan (JANGAN izinkan admin)
        if (!in_array($role, ['driver', 'pasangan'], true)) {
            $errors[] = 'Pilihan peran tidak valid.';
            $role = 'driver';
        }

        if ($nama === '') {
            $errors[] = 'Nama lengkap wajib diisi.';
        } elseif (strlen($nama) > 100) {
            $errors[] = 'Nama lengkap maksimal 100 karakter.';
        }

        if ($email === '') {
            $errors[] = 'Email wajib diisi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        } elseif (strlen($email) > 100) {
            $errors[] = 'Email maksimal 100 karakter.';
        }

        if ($password === '') {
            $errors[] = 'Password wajib diisi.';
        } elseif (strlen($password) < 6) {
            $errors[] = 'Password minimal 6 karakter.';
        }

        if ($konfirmasiPassword === '') {
            $errors[] = 'Konfirmasi password wajib diisi.';
        } elseif ($password !== $konfirmasiPassword) {
            $errors[] = 'Konfirmasi password tidak cocok.';
        }

        if ($role === 'pasangan' && $kodeTautanInput === '') {
            $errors[] = 'Kode Tautan Driver wajib diisi untuk akun Pasangan / Istri.';
        }

        // Validasi database: cek duplikasi email & validitas kode tautan driver (jika pasangan)
        if (empty($errors)) {
            try {
                $stmtCek = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                $stmtCek->execute([':email' => $email]);

                if ($stmtCek->fetch()) {
                    $errors[] = 'Email sudah terdaftar. Silakan gunakan email lain atau langsung masuk.';
                } else {
                    $kodeTautanSimpan = null;
                    $linkedDriverId   = null;
                    $targetHarian     = 150000;

                    if ($role === 'driver') {
                        $kodeTautanSimpan = generate_driver_kode_tautan($pdo);
                        $linkedDriverId   = null;
                        $targetHarian     = 150000;
                    } else {
                        // Cek kode tautan milik driver aktif
                        $stmtDriver = $pdo->prepare(
                            "SELECT id FROM users
                             WHERE kode_tautan = :kode AND role = 'driver' AND status = 'aktif'
                             LIMIT 1"
                        );
                        $stmtDriver->execute([':kode' => $kodeTautanInput]);
                        $driverCocok = $stmtDriver->fetch();

                        if (!$driverCocok) {
                            $errors[] = 'Kode Tautan Driver tidak ditemukan atau akun driver sedang tidak aktif.';
                        } else {
                            $linkedDriverId   = (int) $driverCocok['id'];
                            $kodeTautanSimpan = null;
                            $targetHarian     = 0;
                        }
                    }

                    if (empty($errors)) {
                        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                        $stmtInsert = $pdo->prepare(
                            "INSERT INTO users (nama, email, password, role, kode_tautan, linked_driver_id, status, target_harian)
                             VALUES (:nama, :email, :password, :role, :kode_tautan, :linked_driver_id, 'aktif', :target_harian)"
                        );
                        $stmtInsert->execute([
                            ':nama'             => $nama,
                            ':email'            => $email,
                            ':password'         => $hashedPassword,
                            ':role'             => $role,
                            ':kode_tautan'      => $kodeTautanSimpan,
                            ':linked_driver_id' => $linkedDriverId,
                            ':target_harian'    => $targetHarian,
                        ]);

                        $_SESSION['flash_success'] = 'Pendaftaran berhasil! Silakan masuk dengan akun Anda.';
                        header('Location: login.php');
                        exit;
                    }
                }
            } catch (Throwable $ex) {
                $errors[] = 'Terjadi kesalahan saat menyimpan data. Silakan coba beberapa saat lagi.';
            }
        }
    }
}

$isPasangan = ($role === 'pasangan');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#16a34a">
    <title>Daftar Akun - CATATAN OJOL</title>
    <link rel="manifest" href="../manifest.json">
    <script src="https://cdn.tailwindcss.com"></script>
    <?php require_once __DIR__ . '/../komponen/theme_head.php'; ?>
</head>
<body class="bg-gray-50 text-gray-800 antialiased">
    <main class="max-w-md mx-auto min-h-screen flex flex-col justify-center px-5 py-8">
        <!-- Brand Header -->
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-green-600 text-white shadow-sm mb-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">CATATAN OJOL</h1>
            <p class="text-sm text-gray-500 mt-1">Buat akun untuk mulai catat atau pantau penghasilan</p>
        </div>

        <!-- Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <div class="flex items-center justify-between gap-2 mb-4">
                <h2 class="text-lg font-semibold text-gray-900">Daftar Akun Baru</h2>
                <button
                    type="button"
                    data-theme-toggle
                    onclick="window.toggleCatatanOjolTheme()"
                    aria-label="Ubah tema terang atau gelap"
                    title="Beralih ke Mode Gelap"
                    class="w-9 h-9 rounded-xl bg-gray-100 hover:bg-gray-200 border border-gray-200 text-gray-600 flex items-center justify-center transition shrink-0"
                >
                    <svg data-icon-moon xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                    </svg>
                    <svg data-icon-sun xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                    </svg>
                </button>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="mb-5 rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-700" role="alert">
                    <p class="font-semibold mb-1">Periksa kembali data Anda:</p>
                    <ul class="list-disc list-inside space-y-1">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php" class="space-y-4" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <!-- Pilihan Peran (Role) -->
                <div>
                    <span class="block text-sm font-medium text-gray-700 mb-2">Daftar Sebagai</span>
                    <div class="grid grid-cols-2 gap-2.5">
                        <label
                            id="card-role-driver"
                            class="cursor-pointer rounded-xl border p-3 transition flex flex-col gap-1 <?= !$isPasangan ? 'border-green-600 bg-green-50 text-green-800 ring-2 ring-green-600/20' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-bold">Driver Ojol</span>
                                <input
                                    type="radio"
                                    name="role"
                                    value="driver"
                                    id="role_driver"
                                    <?= !$isPasangan ? 'checked' : '' ?>
                                    class="accent-green-600 w-4 h-4"
                                >
                            </div>
                            <span class="text-[11px] leading-snug text-gray-500">Catat penghasilan &amp; pengeluaran harian</span>
                        </label>

                        <label
                            id="card-role-pasangan"
                            class="cursor-pointer rounded-xl border p-3 transition flex flex-col gap-1 <?= $isPasangan ? 'border-green-600 bg-green-50 text-green-800 ring-2 ring-green-600/20' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50' ?>"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-bold">Pasangan / Istri</span>
                                <input
                                    type="radio"
                                    name="role"
                                    value="pasangan"
                                    id="role_pasangan"
                                    <?= $isPasangan ? 'checked' : '' ?>
                                    class="accent-green-600 w-4 h-4"
                                >
                            </div>
                            <span class="text-[11px] leading-snug text-gray-500">Mode Pantau laporan driver</span>
                        </label>
                    </div>
                </div>

                <!-- Input Kode Tautan Driver (Muncul hanya jika Pasangan dipilih) -->
                <div id="wrap-kode-tautan" class="<?= $isPasangan ? '' : 'hidden' ?>">
                    <label for="kode_tautan" class="block text-sm font-medium text-gray-700 mb-1.5">Kode Tautan Driver</label>
                    <input
                        type="text"
                        id="kode_tautan"
                        name="kode_tautan"
                        value="<?= e($kodeTautanInput) ?>"
                        maxlength="12"
                        <?= $isPasangan ? 'required' : '' ?>
                        placeholder="Contoh: OJOL-4829"
                        class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base font-mono uppercase tracking-wider text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                    >
                    <p class="text-xs text-gray-500 mt-1">Minta kode tautan dari akun Driver Ojol yang ingin Anda pantau.</p>
                </div>

                <div>
                    <label for="nama" class="block text-sm font-medium text-gray-700 mb-1.5">Nama Lengkap</label>
                    <input
                        type="text"
                        id="nama"
                        name="nama"
                        value="<?= e($nama) ?>"
                        required
                        maxlength="100"
                        autocomplete="name"
                        placeholder="Contoh: Budi Santoso"
                        class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                    >
                </div>

                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700 mb-1.5">Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= e($email) ?>"
                        required
                        maxlength="100"
                        autocomplete="email"
                        inputmode="email"
                        placeholder="nama@email.com"
                        class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 text-base text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                    >
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700 mb-1.5">Password</label>
                    <div class="relative">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            required
                            minlength="6"
                            autocomplete="new-password"
                            placeholder="Minimal 6 karakter"
                            class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 pr-12 text-base text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                        >
                        <button
                            type="button"
                            data-toggle-password="password"
                            aria-label="Tampilkan atau sembunyikan password"
                            class="absolute inset-y-0 right-0 flex items-center px-3.5 text-sm font-medium text-gray-500 hover:text-gray-700"
                        >Lihat</button>
                    </div>
                </div>

                <div>
                    <label for="konfirmasi_password" class="block text-sm font-medium text-gray-700 mb-1.5">Konfirmasi Password</label>
                    <div class="relative">
                        <input
                            type="password"
                            id="konfirmasi_password"
                            name="konfirmasi_password"
                            required
                            minlength="6"
                            autocomplete="new-password"
                            placeholder="Ulangi password Anda"
                            class="w-full rounded-xl border border-gray-300 bg-white px-4 py-3 pr-12 text-base text-gray-900 placeholder-gray-400 focus:border-green-600 focus:ring-2 focus:ring-green-600/20 focus:outline-none transition"
                        >
                        <button
                            type="button"
                            data-toggle-password="konfirmasi_password"
                            aria-label="Tampilkan atau sembunyikan konfirmasi password"
                            class="absolute inset-y-0 right-0 flex items-center px-3.5 text-sm font-medium text-gray-500 hover:text-gray-700"
                        >Lihat</button>
                    </div>
                </div>

                <button
                    type="submit"
                    class="w-full rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white font-semibold text-base py-3.5 px-4 shadow-sm transition mt-2"
                >
                    Daftar Sekarang
                </button>
            </form>

            <p class="text-center text-sm text-gray-600 mt-6">
                Sudah punya akun?
                <a href="login.php" class="font-semibold text-green-600 hover:text-green-700 underline-offset-2 hover:underline">Masuk di sini</a>
            </p>
        </div>
    </main>

    <script>
        (function () {
            var radioDriver   = document.getElementById('role_driver');
            var radioPasangan = document.getElementById('role_pasangan');
            var cardDriver    = document.getElementById('card-role-driver');
            var cardPasangan  = document.getElementById('card-role-pasangan');
            var wrapKode      = document.getElementById('wrap-kode-tautan');
            var inputKode     = document.getElementById('kode_tautan');

            function syncRoleUI() {
                var isPasangan = radioPasangan && radioPasangan.checked;

                if (cardDriver && cardPasangan) {
                    if (isPasangan) {
                        cardPasangan.className = 'cursor-pointer rounded-xl border p-3 transition flex flex-col gap-1 border-green-600 bg-green-50 text-green-800 ring-2 ring-green-600/20';
                        cardDriver.className   = 'cursor-pointer rounded-xl border p-3 transition flex flex-col gap-1 border-gray-200 bg-white text-gray-700 hover:bg-gray-50';
                    } else {
                        cardDriver.className   = 'cursor-pointer rounded-xl border p-3 transition flex flex-col gap-1 border-green-600 bg-green-50 text-green-800 ring-2 ring-green-600/20';
                        cardPasangan.className = 'cursor-pointer rounded-xl border p-3 transition flex flex-col gap-1 border-gray-200 bg-white text-gray-700 hover:bg-gray-50';
                    }
                }

                if (wrapKode && inputKode) {
                    if (isPasangan) {
                        wrapKode.classList.remove('hidden');
                        inputKode.setAttribute('required', 'required');
                    } else {
                        wrapKode.classList.add('hidden');
                        inputKode.removeAttribute('required');
                    }
                }
            }

            if (radioDriver) radioDriver.addEventListener('change', syncRoleUI);
            if (radioPasangan) radioPasangan.addEventListener('change', syncRoleUI);
            syncRoleUI();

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
</body>
</html>
