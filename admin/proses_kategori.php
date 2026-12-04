<?php
require_once __DIR__ . '/../auth/cek_login.php';
require_role(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: categories.php');
    exit;
}

$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    $_SESSION['flash_error'] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    header('Location: categories.php');
    exit;
}

$aksi = trim((string) ($_POST['aksi'] ?? ''));

// =========================================================
// AKSI 1: TAMBAH KATEGORI BARU
// =========================================================
if ($aksi === 'tambah') {
    $namaKategori = trim((string) ($_POST['nama_kategori'] ?? ''));
    $jenis        = trim((string) ($_POST['jenis'] ?? ''));

    if ($namaKategori === '') {
        $_SESSION['flash_error'] = 'Nama kategori wajib diisi.';
        header('Location: categories.php');
        exit;
    }

    if (strlen($namaKategori) > 50) {
        $_SESSION['flash_error'] = 'Nama kategori maksimal 50 karakter.';
        header('Location: categories.php');
        exit;
    }

    if (!in_array($jenis, ['pemasukan', 'pengeluaran'], true)) {
        $_SESSION['flash_error'] = 'Jenis kategori harus Pemasukan atau Pengeluaran.';
        header('Location: categories.php');
        exit;
    }

    try {
        // Cegah duplikat nama kategori pada jenis yang sama
        $stmtDup = $pdo->prepare(
            'SELECT id FROM categories WHERE LOWER(nama_kategori) = LOWER(?) AND jenis = ? LIMIT 1'
        );
        $stmtDup->execute([$namaKategori, $jenis]);

        if ($stmtDup->fetch()) {
            $_SESSION['flash_error'] = 'Kategori "' . $namaKategori . '" pada jenis ' . $jenis . ' sudah ada.';
            header('Location: categories.php');
            exit;
        }

        $stmtInsert = $pdo->prepare(
            'INSERT INTO categories (nama_kategori, jenis) VALUES (?, ?)'
        );
        $stmtInsert->execute([$namaKategori, $jenis]);

        $_SESSION['flash_success'] = 'Kategori "' . $namaKategori . '" berhasil ditambahkan.';
    } catch (PDOException $ex) {
        $_SESSION['flash_error'] = 'Gagal menambahkan kategori. Silakan coba lagi.';
    }

    header('Location: categories.php');
    exit;
}

// =========================================================
// AKSI 2: EDIT KATEGORI
// =========================================================
if ($aksi === 'edit') {
    $idRaw        = trim((string) ($_POST['id'] ?? ''));
    $katId        = filter_var($idRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $namaKategori = trim((string) ($_POST['nama_kategori'] ?? ''));
    $jenis        = trim((string) ($_POST['jenis'] ?? ''));

    if ($katId === false) {
        $_SESSION['flash_error'] = 'Kategori tidak valid.';
        header('Location: categories.php');
        exit;
    }

    $editRedirect = 'categories.php?edit=' . (int) $katId;

    if ($namaKategori === '') {
        $_SESSION['flash_error'] = 'Nama kategori wajib diisi.';
        header('Location: ' . $editRedirect);
        exit;
    }

    if (strlen($namaKategori) > 50) {
        $_SESSION['flash_error'] = 'Nama kategori maksimal 50 karakter.';
        header('Location: ' . $editRedirect);
        exit;
    }

    if (!in_array($jenis, ['pemasukan', 'pengeluaran'], true)) {
        $_SESSION['flash_error'] = 'Jenis kategori harus Pemasukan atau Pengeluaran.';
        header('Location: ' . $editRedirect);
        exit;
    }

    try {
        $stmtAda = $pdo->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
        $stmtAda->execute([(int) $katId]);
        if (!$stmtAda->fetch()) {
            $_SESSION['flash_error'] = 'Kategori tidak ditemukan.';
            header('Location: categories.php');
            exit;
        }

        // Cegah duplikat pada jenis yang sama (kecuali dirinya sendiri)
        $stmtDup = $pdo->prepare(
            'SELECT id FROM categories WHERE LOWER(nama_kategori) = LOWER(?) AND jenis = ? AND id <> ? LIMIT 1'
        );
        $stmtDup->execute([$namaKategori, $jenis, (int) $katId]);
        if ($stmtDup->fetch()) {
            $_SESSION['flash_error'] = 'Kategori "' . $namaKategori . '" pada jenis ' . $jenis . ' sudah ada.';
            header('Location: ' . $editRedirect);
            exit;
        }

        $stmtUpdate = $pdo->prepare(
            'UPDATE categories SET nama_kategori = ?, jenis = ? WHERE id = ?'
        );
        $stmtUpdate->execute([$namaKategori, $jenis, (int) $katId]);

        $_SESSION['flash_success'] = 'Kategori berhasil diperbarui menjadi "' . $namaKategori . '".';
    } catch (PDOException $ex) {
        $_SESSION['flash_error'] = 'Gagal memperbarui kategori. Silakan coba lagi.';
        header('Location: ' . $editRedirect);
        exit;
    }

    header('Location: categories.php');
    exit;
}

// =========================================================
// AKSI 3: HAPUS KATEGORI (AMAN TERHADAP ON DELETE RESTRICT)
// =========================================================
if ($aksi === 'hapus') {
    $idRaw = trim((string) ($_POST['id'] ?? ''));
    $katId = filter_var($idRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($katId === false) {
        $_SESSION['flash_error'] = 'Kategori tidak valid.';
        header('Location: categories.php');
        exit;
    }

    try {
        // Cek terlebih dahulu apakah kategori masih dipakai oleh transaksi
        $stmtPakai = $pdo->prepare('SELECT COUNT(*) AS total FROM transactions WHERE category_id = ?');
        $stmtPakai->execute([(int) $katId]);
        $jumlahPakai = (int) (($stmtPakai->fetch()['total']) ?? 0);

        if ($jumlahPakai > 0) {
            $_SESSION['flash_error'] = 'Kategori tidak dapat dihapus karena masih digunakan pada data transaksi.';
            header('Location: categories.php');
            exit;
        }

        $stmtDelete = $pdo->prepare('DELETE FROM categories WHERE id = ?');
        $stmtDelete->execute([(int) $katId]);

        if ($stmtDelete->rowCount() > 0) {
            $_SESSION['flash_success'] = 'Kategori berhasil dihapus.';
        } else {
            $_SESSION['flash_error'] = 'Kategori tidak ditemukan atau sudah dihapus.';
        }
    } catch (PDOException $ex) {
        // Tangkap error constraint ON DELETE RESTRICT agar tidak pernah crash
        $_SESSION['flash_error'] = 'Kategori tidak dapat dihapus karena masih digunakan pada data transaksi.';
    }

    header('Location: categories.php');
    exit;
}

$_SESSION['flash_error'] = 'Aksi tidak dikenali.';
header('Location: categories.php');
exit;
