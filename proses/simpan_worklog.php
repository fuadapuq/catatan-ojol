<?php
require_once __DIR__ . '/../auth/cek_login.php';
require_role(['driver']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit;
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    $_SESSION['flash_error'] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    header('Location: ../index.php');
    exit;
}

$userId     = (int) $_SESSION['user_id'];
$tanggalRaw = trim((string) ($_POST['tanggal'] ?? ''));
$tanggal    = ($tanggalRaw === '') ? date('Y-m-d') : $tanggalRaw;

// Validasi tanggal format YYYY-MM-DD valid
$dt = DateTime::createFromFormat('!Y-m-d', $tanggal);
if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
    $_SESSION['flash_error'] = 'Format tanggal log on-bid tidak valid.';
    header('Location: ../index.php');
    exit;
}

// Validasi jam_onbid (0.5 s.d. 24.0; dukung koma dari keyboard HP)
$jamRaw        = trim((string) ($_POST['jam_onbid'] ?? ''));
$jamNormalized = str_replace(',', '.', $jamRaw);

if ($jamNormalized === '' || !is_numeric($jamNormalized)) {
    $_SESSION['flash_error'] = 'Jam on-bid harus berupa angka antara 0,5 sampai 24 jam.';
    header('Location: ../index.php');
    exit;
}

$jamFloat = round((float) $jamNormalized, 1);
if (!is_finite($jamFloat) || $jamFloat < 0.5 || $jamFloat > 24.0) {
    $_SESSION['flash_error'] = 'Jam on-bid harus bernilai antara 0,5 sampai 24 jam.';
    header('Location: ../index.php');
    exit;
}

// Validasi jumlah_order (bilangan bulat 0 s.d. 200)
$orderRaw   = trim((string) ($_POST['jumlah_order'] ?? ''));
$orderValid = filter_var(
    $orderRaw,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0, 'max_range' => 200]]
);

if ($orderValid === false) {
    $_SESSION['flash_error'] = 'Jumlah order harus berupa bilangan bulat antara 0 sampai 200.';
    header('Location: ../index.php');
    exit;
}

try {
    $stmtUpsert = $pdo->prepare(
        'INSERT INTO work_logs (user_id, tanggal, jam_onbid, jumlah_order)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
             jam_onbid = VALUES(jam_onbid),
             jumlah_order = VALUES(jumlah_order)'
    );
    $stmtUpsert->execute([
        $userId,
        $tanggal,
        number_format($jamFloat, 1, '.', ''),
        (int) $orderValid,
    ]);

    $_SESSION['flash_success'] = 'Log jam on-bid berhasil disimpan.';
} catch (PDOException $ex) {
    $_SESSION['flash_error'] = 'Gagal menyimpan log jam on-bid. Pastikan migrasi tabel work_logs sudah dijalankan.';
}

header('Location: ../index.php');
exit;
