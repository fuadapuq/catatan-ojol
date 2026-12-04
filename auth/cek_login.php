<?php
require_once __DIR__ . '/../config/koneksi.php';

if (!function_exists('get_app_base_url')) {
    /**
     * Hitung base URL aplikasi secara otomatis agar aman dipanggil
     * dari root maupun subfolder (auth/, proses/, admin/) baik di localhost maupun domain root.
     */
    function get_app_base_url(): string
    {
        $projectRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: dirname(__DIR__));
        $scriptFile  = $_SERVER['SCRIPT_FILENAME'] ?? '';
        $scriptDir   = $scriptFile !== ''
            ? str_replace('\\', '/', realpath(dirname($scriptFile)) ?: dirname($scriptFile))
            : '';

        $depth = 0;
        if ($scriptDir !== '') {
            if (strcasecmp($scriptDir, $projectRoot) === 0) {
                $depth = 0;
            } elseif (stripos($scriptDir, $projectRoot . '/') === 0) {
                $relative = trim(substr($scriptDir, strlen($projectRoot)), '/');
                if ($relative !== '') {
                    $depth = substr_count($relative, '/') + 1;
                }
            }
        }

        $scriptName   = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $scriptUrlDir = str_replace('\\', '/', dirname($scriptName));
        $scriptUrlDir = rtrim($scriptUrlDir, '/');

        if ($depth > 0 && $scriptUrlDir !== '') {
            $parts = explode('/', ltrim($scriptUrlDir, '/'));
            if (count($parts) >= $depth) {
                $baseParts = array_slice($parts, 0, count($parts) - $depth);
                $baseUrl   = empty($baseParts) ? '' : '/' . implode('/', $baseParts);
            } else {
                $baseUrl = '';
            }
        } else {
            $baseUrl = $scriptUrlDir;
        }

        return $baseUrl;
    }
}

if (!function_exists('require_role')) {
    /**
     * Batasi akses halaman hanya untuk daftar role yang diizinkan.
     *
     * @param array<int, string> $allowedRoles
     */
    function require_role(array $allowedRoles): void
    {
        $currentRole = (string) ($_SESSION['user_role'] ?? '');
        if (!in_array($currentRole, $allowedRoles, true)) {
            if ($currentRole === 'pasangan' && in_array('driver', $allowedRoles, true)) {
                $_SESSION['flash_error'] = 'Akses ditolak: Mode Pasangan hanya memiliki hak akses lihat (Read-Only).';
            } else {
                $_SESSION['flash_error'] = 'Anda tidak memiliki izin untuk mengakses halaman tersebut.';
            }

            $baseUrl = get_app_base_url();
            $target  = ($currentRole === 'admin')
                ? $baseUrl . '/admin/index.php'
                : $baseUrl . '/index.php';

            header('Location: ' . $target);
            exit;
        }
    }
}

if (!function_exists('get_effective_driver_id')) {
    /**
     * Mengembalikan ID driver yang datanya sedang dilihat:
     * - role 'pasangan' => linked_driver_id
     * - role 'driver'   => user_id sendiri
     */
    function get_effective_driver_id(): int
    {
        $role = (string) ($_SESSION['user_role'] ?? 'driver');
        if ($role === 'pasangan') {
            return (int) ($_SESSION['linked_driver_id'] ?? 0);
        }

        return (int) ($_SESSION['user_id'] ?? 0);
    }
}

// 1. Cek apakah user sudah login
if (empty($_SESSION['user_id'])) {
    header('Location: ' . get_app_base_url() . '/auth/login.php');
    exit;
}

// 2. Pengecekan ringan ke tabel users untuk memastikan akun masih aktif & sinkronisasi session RBAC
$stmtAuth = $pdo->prepare(
    'SELECT id, nama, role, linked_driver_id, status FROM users WHERE id = ? LIMIT 1'
);
$stmtAuth->execute([(int) $_SESSION['user_id']]);
$authUser = $stmtAuth->fetch();

if (!$authUser || ($authUser['status'] ?? '') !== 'aktif') {
    $pesanError = !$authUser
        ? 'Sesi akun tidak valid. Silakan masuk kembali.'
        : 'Akun Anda sedang dinonaktifkan oleh Admin.';

    $_SESSION = [];
    session_unset();

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();

    session_start();
    $_SESSION['flash_error'] = $pesanError;

    header('Location: ' . get_app_base_url() . '/auth/login.php');
    exit;
}

$_SESSION['user_nama']        = (string) $authUser['nama'];
$_SESSION['user_role']        = (string) $authUser['role'];
$_SESSION['linked_driver_id'] = $authUser['linked_driver_id'] !== null
    ? (int) $authUser['linked_driver_id']
    : null;
