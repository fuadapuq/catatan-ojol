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

// Ambil flash message sukses (misalnya dari halaman register)
$flashSuccess = '';
if (!empty($_SESSION['flash_success'])) {
    $flashSuccess = (string) $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

// Ambil flash message error (misalnya jika akun dinonaktifkan oleh Admin)
$error = '';
if (!empty($_SESSION['flash_error'])) {
    $error = (string) $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $email     = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password  = (string) ($_POST['password'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } elseif ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'SELECT id, nama, email, password, role, linked_driver_id, status
                 FROM users
                 WHERE email = :email
                 LIMIT 1'
            );
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                if (($user['status'] ?? '') !== 'aktif') {
                    $error = 'Akun Anda sedang dinonaktifkan oleh Admin.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id']          = (int) $user['id'];
                    $_SESSION['user_nama']        = (string) $user['nama'];
                    $_SESSION['user_role']        = (string) $user['role'];
                    $_SESSION['linked_driver_id'] = $user['linked_driver_id'] !== null
                        ? (int) $user['linked_driver_id']
                        : null;

                    $redirectTarget = ($user['role'] === 'admin')
                        ? '../admin/index.php'
                        : '../index.php';

                    header('Location: ' . $redirectTarget);
                    exit;
                }
            } else {
                $error = 'Email atau password salah.';
            }
        } catch (PDOException $ex) {
            $error = 'Terjadi kesalahan sistem. Silakan coba beberapa saat lagi.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#16a34a">
    <title>Masuk - CATATAN OJOL</title>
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
            <p class="text-sm text-gray-500 mt-1">Catat pemasukan &amp; pengeluaran harian dengan mudah</p>
        </div>

        <!-- Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <div class="flex items-center justify-between gap-2 mb-4">
                <h2 class="text-lg font-semibold text-gray-900">Masuk ke Akun</h2>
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

            <?php if ($flashSuccess !== ''): ?>
                <div class="mb-5 rounded-xl bg-green-50 border border-green-200 p-4 text-sm text-green-800 flex items-start gap-2.5" role="status">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-green-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span><?= e($flashSuccess) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="mb-5 rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-700 flex items-start gap-2.5" role="alert">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php" class="space-y-4" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700 mb-1.5">Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= e($email) ?>"
                        required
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
                            autocomplete="current-password"
                            placeholder="Masukkan password Anda"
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

                <button
                    type="submit"
                    class="w-full rounded-xl bg-green-600 hover:bg-green-700 active:bg-green-800 text-white font-semibold text-base py-3.5 px-4 shadow-sm transition mt-2"
                >
                    Masuk
                </button>
            </form>

            <p class="text-center text-sm text-gray-600 mt-6">
                Belum punya akun?
                <a href="register.php" class="font-semibold text-green-600 hover:text-green-700 underline-offset-2 hover:underline">Daftar di sini</a>
            </p>
        </div>
    </main>

    <script>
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
</body>
</html>
