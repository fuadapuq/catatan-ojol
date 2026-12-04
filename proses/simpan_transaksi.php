<?php
require_once __DIR__ . '/../auth/cek_login.php';
require_role(['driver']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../catat.php');
    exit;
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    $_SESSION['flash_error'] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    header('Location: ../catat.php');
    exit;
}

$userId           = (int) $_SESSION['user_id'];
$categoryIdRaw    = trim((string) ($_POST['category_id'] ?? ''));
$metodePembayaran = trim((string) ($_POST['metode_pembayaran'] ?? ''));
$nominalRaw       = trim((string) ($_POST['nominal'] ?? ''));
$tanggal          = trim((string) ($_POST['tanggal'] ?? ''));
$catatanRaw       = trim((string) ($_POST['catatan'] ?? ''));

// Validasi category_id
$categoryId = filter_var($categoryIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($categoryId === false) {
    $_SESSION['flash_error'] = 'Silakan pilih kategori transaksi yang valid.';
    header('Location: ../catat.php');
    exit;
}

// Cek keberadaan kategori di tabel categories
$stmtKat = $pdo->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
$stmtKat->execute([(int) $categoryId]);
if (!$stmtKat->fetch()) {
    $_SESSION['flash_error'] = 'Kategori transaksi tidak ditemukan.';
    header('Location: ../catat.php');
    exit;
}

// Validasi metode_pembayaran
if (!in_array($metodePembayaran, ['tunai', 'non_tunai'], true)) {
    $_SESSION['flash_error'] = 'Metode pembayaran harus Tunai atau Non-Tunai.';
    header('Location: ../catat.php');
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
    header('Location: ../catat.php');
    exit;
}

// Validasi tanggal format YYYY-MM-DD valid
$dt = DateTime::createFromFormat('Y-m-d', $tanggal);
if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
    $_SESSION['flash_error'] = 'Format tanggal tidak valid.';
    header('Location: ../catat.php');
    exit;
}

// Validasi catatan opsional
if (strlen($catatanRaw) > 255) {
    $_SESSION['flash_error'] = 'Catatan maksimal 255 karakter.';
    header('Location: ../catat.php');
    exit;
}
$catatan = ($catatanRaw === '') ? null : $catatanRaw;

try {
    $stmtInsert = $pdo->prepare(
        'INSERT INTO transactions (user_id, category_id, metode_pembayaran, nominal, catatan, tanggal)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmtInsert->execute([
        $userId,
        (int) $categoryId,
        $metodePembayaran,
        (int) $nominal,
        $catatan,
        $tanggal,
    ]);

    $_SESSION['flash_success'] = 'Catatan transaksi berhasil disimpan.';
    header('Location: ../index.php');
    exit;
} catch (PDOException $ex) {
    $_SESSION['flash_error'] = 'Gagal menyimpan catatan transaksi. Silakan coba lagi.';
    header('Location: ../catat.php');
    exit;
}
