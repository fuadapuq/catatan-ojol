<?php
require_once __DIR__ . '/../auth/cek_login.php';
require_role(['driver']);

$redirectTarget = file_exists(__DIR__ . '/../rekap.php') ? '../rekap.php' : '../index.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $redirectTarget);
    exit;
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    $_SESSION['flash_error'] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    header('Location: ' . $redirectTarget);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$idRaw  = trim((string) ($_POST['id'] ?? ''));
$trxId  = filter_var($idRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($trxId === false) {
    $_SESSION['flash_error'] = 'Transaksi tidak valid.';
    header('Location: ' . $redirectTarget);
    exit;
}

try {
    $stmtDelete = $pdo->prepare('DELETE FROM transactions WHERE id = ? AND user_id = ?');
    $stmtDelete->execute([(int) $trxId, $userId]);

    if ($stmtDelete->rowCount() > 0) {
        $_SESSION['flash_success'] = 'Catatan transaksi berhasil dihapus.';
    } else {
        $_SESSION['flash_error'] = 'Data transaksi tidak ditemukan atau sudah dihapus.';
    }
} catch (PDOException $ex) {
    $_SESSION['flash_error'] = 'Gagal menghapus catatan transaksi. Silakan coba lagi.';
}

header('Location: ' . $redirectTarget);
exit;
