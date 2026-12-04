<?php
require_once __DIR__ . '/../auth/cek_login.php';
require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: users.php');
    exit;
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    $_SESSION['flash_error'] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    header('Location: users.php');
    exit;
}

$currentAdminId = (int) $_SESSION['user_id'];
$targetIdRaw    = trim((string) ($_POST['user_id'] ?? ''));
$targetUserId   = filter_var($targetIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$statusBaru     = trim((string) ($_POST['status_baru'] ?? ''));

if ($targetUserId === false || !in_array($statusBaru, ['aktif', 'nonaktif'], true)) {
    $_SESSION['flash_error'] = 'Permintaan perubahan status pengguna tidak valid.';
    header('Location: users.php');
    exit;
}

// Larang mengubah status akun Admin yang sedang login
if ((int) $targetUserId === $currentAdminId) {
    $_SESSION['flash_error'] = 'Anda tidak dapat mengubah status akun Anda sendiri.';
    header('Location: users.php');
    exit;
}

try {
    $stmtCek = $pdo->prepare('SELECT id, nama, role, status FROM users WHERE id = ? LIMIT 1');
    $stmtCek->execute([(int) $targetUserId]);
    $targetUser = $stmtCek->fetch();

    if (!$targetUser) {
        $_SESSION['flash_error'] = 'Akun pengguna tidak ditemukan.';
        header('Location: users.php');
        exit;
    }

    // Larang mengubah status akun Admin lain
    if ($targetUser['role'] === 'admin') {
        $_SESSION['flash_error'] = 'Status akun dengan peran Admin tidak dapat diubah.';
        header('Location: users.php');
        exit;
    }

    $stmtUpdate = $pdo->prepare(
        "UPDATE users SET status = ? WHERE id = ? AND role <> 'admin'"
    );
    $stmtUpdate->execute([$statusBaru, (int) $targetUserId]);

    $labelStatus = ($statusBaru === 'aktif') ? 'diaktifkan kembali' : 'dinonaktifkan';
    $_SESSION['flash_success'] = 'Akun ' . $targetUser['nama'] . ' berhasil ' . $labelStatus . '.';
} catch (PDOException $ex) {
    $_SESSION['flash_error'] = 'Terjadi kesalahan saat memperbarui status pengguna.';
}

header('Location: users.php');
exit;
