<?php
require_once __DIR__ . '/../auth/cek_login.php';
require_role(['driver', 'pasangan']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../profil.php');
    exit;
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    $_SESSION['flash_error'] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    header('Location: ../profil.php');
    exit;
}

$userId   = (int) $_SESSION['user_id'];
$userRole = (string) ($_SESSION['user_role'] ?? 'driver');
$aksi     = (string) ($_POST['aksi'] ?? '');

/**
 * Generate kode tautan unik berformat OJOL-XXXX untuk driver.
 */
function generate_new_driver_code(PDO $pdo): string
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

// =========================================================
// AKSI 1: UBAH INFO PROFIL (Nama & Target Harian untuk Driver; Nama saja untuk Pasangan)
// =========================================================
if ($aksi === 'update_info') {
    $nama = trim((string) ($_POST['nama'] ?? ''));

    if ($nama === '') {
        $_SESSION['flash_error'] = 'Nama lengkap wajib diisi.';
        header('Location: ../profil.php');
        exit;
    }

    if (strlen($nama) > 100) {
        $_SESSION['flash_error'] = 'Nama lengkap maksimal 100 karakter.';
        header('Location: ../profil.php');
        exit;
    }

    if ($userRole === 'pasangan') {
        try {
            $stmt = $pdo->prepare('UPDATE users SET nama = :nama WHERE id = :id');
            $stmt->execute([
                ':nama' => $nama,
                ':id'   => $userId,
            ]);

            $_SESSION['user_nama']     = $nama;
            $_SESSION['flash_success'] = 'Nama profil berhasil diperbarui.';
        } catch (PDOException $ex) {
            $_SESSION['flash_error'] = 'Gagal memperbarui profil. Silakan coba beberapa saat lagi.';
        }

        header('Location: ../profil.php');
        exit;
    }

    // Role driver: validasi dan perbarui nama + target_harian
    $targetRaw   = trim((string) ($_POST['target_harian'] ?? ''));
    $targetValid = filter_var(
        $targetRaw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 2000000000]]
    );

    if ($targetValid === false) {
        $_SESSION['flash_error'] = 'Target harian harus berupa angka bulat minimal 0.';
        header('Location: ../profil.php');
        exit;
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE users
             SET nama = :nama, target_harian = :target_harian
             WHERE id = :id'
        );
        $stmt->execute([
            ':nama'          => $nama,
            ':target_harian' => (int) $targetValid,
            ':id'            => $userId,
        ]);

        $_SESSION['user_nama']     = $nama;
        $_SESSION['flash_success'] = 'Profil dan target harian berhasil diperbarui.';
    } catch (PDOException $ex) {
        $_SESSION['flash_error'] = 'Gagal memperbarui profil. Silakan coba beberapa saat lagi.';
    }

    header('Location: ../profil.php');
    exit;
}

// =========================================================
// AKSI 2: GANTI PASSWORD
// =========================================================
if ($aksi === 'update_password') {
    $passwordLama       = (string) ($_POST['password_lama'] ?? '');
    $passwordBaru       = (string) ($_POST['password_baru'] ?? '');
    $konfirmasiPassword = (string) ($_POST['konfirmasi_password'] ?? '');

    if ($passwordLama === '' || $passwordBaru === '' || $konfirmasiPassword === '') {
        $_SESSION['flash_error'] = 'Semua kolom password wajib diisi.';
        header('Location: ../profil.php');
        exit;
    }

    if (strlen($passwordBaru) < 6) {
        $_SESSION['flash_error'] = 'Password baru minimal 6 karakter.';
        header('Location: ../profil.php');
        exit;
    }

    if ($passwordBaru !== $konfirmasiPassword) {
        $_SESSION['flash_error'] = 'Konfirmasi password baru tidak cocok.';
        header('Location: ../profil.php');
        exit;
    }

    try {
        $stmtUser = $pdo->prepare('SELECT password FROM users WHERE id = :id LIMIT 1');
        $stmtUser->execute([':id' => $userId]);
        $user = $stmtUser->fetch();

        if (!$user || !password_verify($passwordLama, $user['password'])) {
            $_SESSION['flash_error'] = 'Password lama tidak sesuai.';
            header('Location: ../profil.php');
            exit;
        }

        $hashBaru = password_hash($passwordBaru, PASSWORD_DEFAULT);

        $stmtUpdate = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
        $stmtUpdate->execute([
            ':password' => $hashBaru,
            ':id'       => $userId,
        ]);

        $_SESSION['flash_success'] = 'Password berhasil diperbarui.';
    } catch (PDOException $ex) {
        $_SESSION['flash_error'] = 'Gagal memperbarui password. Silakan coba beberapa saat lagi.';
    }

    header('Location: ../profil.php');
    exit;
}

// =========================================================
// AKSI 3 (KHUSUS DRIVER): BUAT KODE TAUTAN BARU
// =========================================================
if ($aksi === 'regenerate_kode') {
    if ($userRole !== 'driver') {
        $_SESSION['flash_error'] = 'Akses ditolak: Hanya akun Driver yang dapat membuat kode tautan.';
        header('Location: ../profil.php');
        exit;
    }

    try {
        $kodeBaru   = generate_new_driver_code($pdo);
        $stmtUpdate = $pdo->prepare(
            "UPDATE users SET kode_tautan = :kode WHERE id = :id AND role = 'driver'"
        );
        $stmtUpdate->execute([
            ':kode' => $kodeBaru,
            ':id'   => $userId,
        ]);

        $_SESSION['flash_success'] = 'Kode tautan baru berhasil dibuat: ' . $kodeBaru;
    } catch (Throwable $ex) {
        $_SESSION['flash_error'] = 'Gagal membuat kode tautan baru. Silakan coba lagi.';
    }

    header('Location: ../profil.php');
    exit;
}

// =========================================================
// AKSI 4 (KHUSUS DRIVER): PUTUSKAN TAUTAN PASANGAN
// =========================================================
if ($aksi === 'putus_tautan') {
    if ($userRole !== 'driver') {
        $_SESSION['flash_error'] = 'Akses ditolak: Hanya akun Driver yang dapat memutuskan tautan pasangan.';
        header('Location: ../profil.php');
        exit;
    }

    $pasanganIdRaw = trim((string) ($_POST['pasangan_id'] ?? ''));
    $pasanganId    = filter_var($pasanganIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($pasanganId === false) {
        $_SESSION['flash_error'] = 'Akun pasangan tidak valid.';
        header('Location: ../profil.php');
        exit;
    }

    try {
        $stmtPutus = $pdo->prepare(
            "UPDATE users
             SET linked_driver_id = NULL
             WHERE id = :pasangan_id AND linked_driver_id = :driver_id AND role = 'pasangan'"
        );
        $stmtPutus->execute([
            ':pasangan_id' => (int) $pasanganId,
            ':driver_id'   => $userId,
        ]);

        if ($stmtPutus->rowCount() > 0) {
            $_SESSION['flash_success'] = 'Tautan akun pasangan berhasil diputuskan.';
        } else {
            $_SESSION['flash_error'] = 'Akun pasangan tidak ditemukan atau sudah tidak tertaut.';
        }
    } catch (PDOException $ex) {
        $_SESSION['flash_error'] = 'Gagal memutuskan tautan. Silakan coba lagi.';
    }

    header('Location: ../profil.php');
    exit;
}

// =========================================================
// AKSI 5 (KHUSUS PASANGAN): TAUTKAN KE DRIVER DENGAN KODE
// =========================================================
if ($aksi === 'tautkan_driver') {
    if ($userRole !== 'pasangan') {
        $_SESSION['flash_error'] = 'Akses ditolak: Fitur ini hanya untuk akun Pasangan.';
        header('Location: ../profil.php');
        exit;
    }

    $kodeInput = strtoupper(trim((string) ($_POST['kode_tautan'] ?? '')));
    if ($kodeInput === '') {
        $_SESSION['flash_error'] = 'Kode Tautan Driver wajib diisi.';
        header('Location: ../profil.php');
        exit;
    }

    try {
        $stmtDriver = $pdo->prepare(
            "SELECT id, nama FROM users
             WHERE kode_tautan = :kode AND role = 'driver' AND status = 'aktif'
             LIMIT 1"
        );
        $stmtDriver->execute([':kode' => $kodeInput]);
        $driver = $stmtDriver->fetch();

        if (!$driver) {
            $_SESSION['flash_error'] = 'Kode Tautan Driver tidak ditemukan atau akun driver sedang tidak aktif.';
            header('Location: ../profil.php');
            exit;
        }

        $driverId = (int) $driver['id'];

        $stmtLink = $pdo->prepare(
            "UPDATE users SET linked_driver_id = :driver_id WHERE id = :id AND role = 'pasangan'"
        );
        $stmtLink->execute([
            ':driver_id' => $driverId,
            ':id'        => $userId,
        ]);

        $_SESSION['linked_driver_id'] = $driverId;
        $_SESSION['flash_success']    = 'Berhasil menautkan akun ke driver ' . $driver['nama'] . '.';
    } catch (PDOException $ex) {
        $_SESSION['flash_error'] = 'Gagal menautkan akun ke driver. Silakan coba lagi.';
    }

    header('Location: ../profil.php');
    exit;
}

$_SESSION['flash_error'] = 'Aksi tidak dikenali.';
header('Location: ../profil.php');
exit;
