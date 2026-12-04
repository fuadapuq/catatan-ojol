<?php
require_once __DIR__ . '/config/koneksi.php';

/**
 * Generate kode tautan unik berformat OJOL-XXXX (4 karakter huruf kapital/angka).
 */
function generate_unique_kode_tautan(PDO $pdo): string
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

    throw new RuntimeException('Gagal menghasilkan kode tautan unik setelah beberapa percobaan.');
}

$setupError         = '';
$jumlahKodeDibuat   = 0;
$adminStatusMessage = '';
$adminInfo          = null;
$daftarDriver       = [];

try {
    // 1. Isi kode_tautan unik untuk semua driver yang kode_tautan-nya masih NULL / kosong
    $stmtDriversNull = $pdo->prepare(
        "SELECT id FROM users WHERE role = 'driver' AND (kode_tautan IS NULL OR kode_tautan = '')"
    );
    $stmtDriversNull->execute();
    $driversTanpaKode = $stmtDriversNull->fetchAll();

    $stmtUpdateKode = $pdo->prepare('UPDATE users SET kode_tautan = ? WHERE id = ?');
    foreach ($driversTanpaKode as $drv) {
        $kodeBaru = generate_unique_kode_tautan($pdo);
        $stmtUpdateKode->execute([$kodeBaru, (int) $drv['id']]);
        $jumlahKodeDibuat++;
    }

    // 2. Cek apakah sudah ada akun Admin; jika belum, buat akun Admin default
    $stmtCekAdmin = $pdo->prepare(
        "SELECT id, nama, email, status FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1"
    );
    $stmtCekAdmin->execute();
    $existingAdmin = $stmtCekAdmin->fetch();

    if (!$existingAdmin) {
        $adminEmail = 'admin@catatanojol.com';
        $stmtCekEmail = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmtCekEmail->execute([$adminEmail]);

        if ($stmtCekEmail->fetch()) {
            $adminStatusMessage = 'Email admin@catatanojol.com sudah dipakai akun lain; tidak membuat duplikat.';
        } else {
            $hashAdmin = password_hash('admin123', PASSWORD_DEFAULT);
            $stmtInsertAdmin = $pdo->prepare(
                "INSERT INTO users (nama, email, password, role, kode_tautan, linked_driver_id, status, target_harian)
                 VALUES (?, ?, ?, 'admin', NULL, NULL, 'aktif', 0)"
            );
            $stmtInsertAdmin->execute(['Administrator', $adminEmail, $hashAdmin]);

            $adminStatusMessage = 'Akun Admin default berhasil dibuat.';
            $adminInfo = [
                'nama'     => 'Administrator',
                'email'    => $adminEmail,
                'password' => 'admin123',
                'status'   => 'aktif',
                'baru'     => true,
            ];
        }
    } else {
        $adminStatusMessage = 'Akun Admin sudah tersedia (setup aman dijalankan ulang tanpa duplikasi).';
        $adminInfo = [
            'nama'     => (string) $existingAdmin['nama'],
            'email'    => (string) $existingAdmin['email'],
            'password' => '(gunakan password yang sudah ada)',
            'status'   => (string) $existingAdmin['status'],
            'baru'     => false,
        ];
    }

    // 3. Ambil seluruh daftar driver beserta kode tautan untuk kebutuhan uji coba
    $stmtAllDrivers = $pdo->prepare(
        "SELECT id, nama, email, kode_tautan, status FROM users WHERE role = 'driver' ORDER BY id ASC"
    );
    $stmtAllDrivers->execute();
    $daftarDriver = $stmtAllDrivers->fetchAll();
} catch (Throwable $ex) {
    $setupError = 'Gagal menjalankan setup role. Pastikan Anda sudah meng-import file migration_roles.sql ke database catatan_ojol terlebih dahulu. Detail: ' . $ex->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#16a34a">
    <title>Setup Role RBAC - CATATAN OJOL</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 text-gray-800 antialiased">
    <main class="max-w-xl mx-auto min-h-screen px-4 py-8 space-y-5">
        <div class="text-center">
            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700 mb-2">
                Utilitas Setup RBAC-1
            </span>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">Setup 3 Role CATATAN OJOL</h1>
            <p class="text-sm text-gray-500 mt-1">Inisialisasi akun Admin default dan kode tautan driver (idempoten)</p>
        </div>

        <?php if ($setupError !== ''): ?>
            <div class="rounded-2xl bg-red-50 border border-red-200 p-5 text-sm text-red-700 shadow-sm" role="alert">
                <p class="font-bold mb-1">Terjadi Kesalahan Setup</p>
                <p><?= e($setupError) ?></p>
            </div>
        <?php else: ?>
            <!-- Status Sukses -->
            <section class="rounded-2xl bg-green-50 border border-green-200 p-5 shadow-sm">
                <div class="flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-green-600 text-white flex items-center justify-center shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                    </span>
                    <div class="text-sm">
                        <p class="font-bold text-green-900">Setup Role Berhasil Dijalankan</p>
                        <ul class="mt-1.5 space-y-1 text-green-800 list-disc list-inside">
                            <li><?= e($adminStatusMessage) ?></li>
                            <li>Kode tautan baru dibuat untuk <strong><?= e((string) $jumlahKodeDibuat) ?></strong> akun driver.</li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- Info Akun Admin -->
            <?php if ($adminInfo !== null): ?>
                <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
                    <h2 class="text-base font-bold text-gray-900 mb-3">Akun Administrator</h2>
                    <div class="rounded-xl bg-gray-50 border border-gray-200 p-4 text-sm space-y-1.5">
                        <div class="flex justify-between gap-2">
                            <span class="text-gray-500">Nama</span>
                            <span class="font-semibold text-gray-900"><?= e($adminInfo['nama']) ?></span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-gray-500">Email</span>
                            <span class="font-mono font-semibold text-gray-900"><?= e($adminInfo['email']) ?></span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-gray-500">Password Default</span>
                            <span class="font-mono font-semibold text-green-700"><?= e($adminInfo['password']) ?></span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-gray-500">Status</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                                <?= e($adminInfo['status']) ?>
                            </span>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Daftar Kode Tautan Driver -->
            <section class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-base font-bold text-gray-900">Daftar Kode Tautan Driver</h2>
                    <span class="text-xs font-semibold text-gray-500 bg-gray-100 px-2.5 py-0.5 rounded-full">
                        <?= e((string) count($daftarDriver)) ?> Driver
                    </span>
                </div>

                <?php if (empty($daftarDriver)): ?>
                    <p class="text-sm text-gray-500 py-4 text-center">
                        Belum ada akun driver terdaftar. Silakan daftar akun driver melalui halaman Register.
                    </p>
                <?php else: ?>
                    <div class="divide-y divide-gray-100">
                        <?php foreach ($daftarDriver as $drv): ?>
                            <div class="py-3 first:pt-1 last:pb-1 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900 truncate"><?= e($drv['nama']) ?></p>
                                    <p class="text-xs text-gray-500 truncate"><?= e($drv['email']) ?></p>
                                </div>
                                <div class="text-right shrink-0">
                                    <span class="inline-block font-mono text-sm font-bold px-3 py-1 rounded-lg bg-green-50 text-green-700 border border-green-200">
                                        <?= e($drv['kode_tautan'] ?? '-') ?>
                                    </span>
                                    <p class="text-[11px] mt-1 <?= $drv['status'] === 'aktif' ? 'text-green-600' : 'text-red-500' ?>">
                                        Status: <?= e($drv['status']) ?>
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Aksi Navigasi -->
            <div class="grid grid-cols-2 gap-3">
                <a href="auth/login.php" class="text-center rounded-xl bg-green-600 hover:bg-green-700 text-white font-semibold text-sm py-3 px-4 shadow-sm transition">
                    Ke Halaman Login
                </a>
                <a href="auth/register.php" class="text-center rounded-xl bg-white hover:bg-gray-50 border border-gray-300 text-gray-800 font-semibold text-sm py-3 px-4 shadow-sm transition">
                    Ke Halaman Register
                </a>
            </div>

            <p class="text-center text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-xl p-3">
                Catatan keamanan: Hapus atau amankan file <code>setup_roles.php</code> setelah proses setup selesai di server produksi.
            </p>
        <?php endif; ?>
    </main>
</body>
</html>
