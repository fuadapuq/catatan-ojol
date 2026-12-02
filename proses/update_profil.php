<?php
require_once __DIR__ . '/../auth/cek_login.php';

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

$userId = (int) $_SESSION['user_id'];
$aksi   = (string) ($_POST['aksi'] ?? '');

if ($aksi === 'update_info') {
    $nama         = trim((string) ($_POST['nama'] ?? ''));
    $targetRaw    = trim((string) ($_POST['target_harian'] ?? ''));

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

        // Perbarui nama di session secara langsung
        $_SESSION['user_nama']     = $nama;
        $_SESSION['flash_success'] = 'Profil dan target harian berhasil diperbarui.';
    } catch (PDOException $ex) {
        $_SESSION['flash_error'] = 'Gagal memperbarui profil. Silakan coba beberapa saat lagi.';
    }

    header('Location: ../profil.php');
    exit;
}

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

$_SESSION['flash_error'] = 'Aksi tidak dikenali.';
header('Location: ../profil.php');
exit;
