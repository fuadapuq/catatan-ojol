<?php
declare(strict_types=1);

// Set timezone default ke WIB (Asia/Jakarta)
date_default_timezone_set('Asia/Jakarta');

// Mulai session secara aman
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Konfigurasi koneksi database MySQL (Laragon lokal)
$db_host = 'localhost';
$db_name = 'catatan_ojol';
$db_user = 'root';
$db_pass = '';
$db_charset = 'utf8mb4';

$dsn = "mysql:host={$db_host};dbname={$db_name};charset={$db_charset}";

$pdo_options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $db_user, $db_pass, $pdo_options);
} catch (PDOException $e) {
    http_response_code(500);
    exit('Koneksi database gagal. Pastikan layanan MySQL aktif dan database catatan_ojol sudah dibuat.');
}

/**
 * Format angka menjadi format mata uang Rupiah.
 *
 * @param int|float|string|null $angka
 * @return string
 */
function rupiah($angka): string
{
    $nilai = (float) ($angka ?? 0);
    $prefix = $nilai < 0 ? '-Rp ' : 'Rp ';
    return $prefix . number_format(abs($nilai), 0, ',', '.');
}

/**
 * Escape string untuk output HTML yang aman dari XSS (UTF-8).
 *
 * @param mixed $str
 * @return string
 */
function e($str): string
{
    return htmlspecialchars((string) ($str ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
