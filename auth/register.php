<?php
require_once __DIR__ . '/../config/koneksi.php';

// Jika sudah login, langsung arahkan ke beranda
if (!empty($_SESSION['user_id'])) {
    header('Location: ../index.php');
    exit;
}

// Generate CSRF token jika belum ada
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$nama   = '';
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken          = $_POST['csrf_token'] ?? '';
    $nama               = trim((string) ($_POST['nama'] ?? ''));
    $email              = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password           = (string) ($_POST['password'] ?? '');
    $konfirmasiPassword = (string) ($_POST['konfirmasi_password'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $errors[] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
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

        // Cek apakah email sudah terdaftar
        if (empty($errors)) {
            try {
                $stmtCek = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                $stmtCek->execute([':email' => $email]);

                if ($stmtCek->fetch()) {
                    $errors[] = 'Email sudah terdaftar. Silakan gunakan email lain atau langsung masuk.';
                } else {
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                    $targetHarian   = 150000;

                    $stmtInsert = $pdo->prepare(
                        'INSERT INTO users (nama, email, password, target_harian)
                         VALUES (:nama, :email, :password, :target_harian)'
                    );
                    $stmtInsert->execute([
                        ':nama'          => $nama,
                        ':email'         => $email,
                        ':password'      => $hashedPassword,
                        ':target_harian' => $targetHarian,
                    ]);

                    $_SESSION['flash_success'] = 'Pendaftaran berhasil! Silakan masuk dengan akun Anda.';
                    header('Location: login.php');
                    exit;
                }
            } catch (PDOException $ex) {
                $errors[] = 'Terjadi kesalahan saat menyimpan data. Silakan coba beberapa saat lagi.';
            }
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
    <title>Daftar Akun - CATATAN OJOL</title>
    <link rel="manifest" href="../manifest.json">
    <script src="https://cdn.tailwindcss.com"></script>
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
            <p class="text-sm text-gray-500 mt-1">Buat akun untuk mulai catat penghasilan harian</p>
        </div>

        <!-- Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Daftar Akun Baru</h2>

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
