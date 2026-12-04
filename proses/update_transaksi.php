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

// Pastikan transaksi benar-benar milik user yang sedang login
$stmtCek = $pdo->prepare('SELECT id FROM transactions WHERE id = ? AND user_id = ? LIMIT 1');
$stmtCek->execute([(int) $trxId, $userId]);
if (!$stmtCek->fetch()) {
    $_SESSION['flash_error'] = 'Data transaksi tidak ditemukan atau bukan milik akun Anda.';
    header('Location: ' . $redirectTarget);
    exit;
}

$editUrl          = '../edit.php?id=' . (int) $trxId;
$categoryIdRaw    = trim((string) ($_POST['category_id'] ?? ''));
$metodePembayaran = trim((string) ($_POST['metode_pembayaran'] ?? ''));
$nominalRaw       = trim((string) ($_POST['nominal'] ?? ''));
$tanggal          = trim((string) ($_POST['tanggal'] ?? ''));
$catatanRaw       = trim((string) ($_POST['catatan'] ?? ''));

// Validasi category_id
$categoryId = filter_var($categoryIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($categoryId === false) {
    $_SESSION['flash_error'] = 'Silakan pilih kategori transaksi yang valid.';
    header('Location: ' . $editUrl);
    exit;
}

$stmtKat = $pdo->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
$stmtKat->execute([(int) $categoryId]);
if (!$stmtKat->fetch()) {
    $_SESSION['flash_error'] = 'Kategori transaksi tidak ditemukan.';
    header('Location: ' . $editUrl);
    exit;
}

// Validasi metode_pembayaran
if (!in_array($metodePembayaran, ['tunai', 'non_tunai'], true)) {
    $_SESSION['flash_error'] = 'Metode pembayaran harus Tunai atau Non-Tunai.';
    header('Location: ' . $editUrl);
    exit;
}

// Validasi nominal (integer > 0)
$nominal = filter_var(
    $nominalRaw,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1, 'max_range' => 2000000000]]
);
if ($nominal === false) {
    $_SESSION['flash_error'] = 'Nominal harus berupa angka bulat lebih dari 0.';
    header('Location: ' . $editUrl);
    exit;
}

// Validasi tanggal format YYYY-MM-DD valid
$dt = DateTime::createFromFormat('Y-m-d', $tanggal);
if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
    $_SESSION['flash_error'] = 'Format tanggal tidak valid.';
    header('Location: ' . $editUrl);
    exit;
}

// Validasi catatan opsional
if (strlen($catatanRaw) > 255) {
    $_SESSION['flash_error'] = 'Catatan maksimal 255 karakter.';
    header('Location: ' . $editUrl);
    exit;
}
$catatan = ($catatanRaw === '') ? null : $catatanRaw;

try {
    $stmtUpdate = $pdo->prepare(
        'UPDATE transactions
         SET category_id = ?, metode_pembayaran = ?, nominal = ?, catatan = ?, tanggal = ?
         WHERE id = ? AND user_id = ?'
    );
    $stmtUpdate->execute([
        (int) $categoryId,
        $metodePembayaran,
        (int) $nominal,
        $catatan,
        $tanggal,
        (int) $trxId,
        $userId,
    ]);

    $_SESSION['flash_success'] = 'Catatan transaksi berhasil diperbarui.';
    header('Location: ' . $redirectTarget);
    exit;
} catch (PDOException $ex) {
    $_SESSION['flash_error'] = 'Gagal memperbarui catatan transaksi. Silakan coba lagi.';
    header('Location: ' . $editUrl);
    exit;
}
