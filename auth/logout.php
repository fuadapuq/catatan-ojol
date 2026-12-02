<?php
require_once __DIR__ . '/../config/koneksi.php';

// Kosongkan seluruh data session
$_SESSION = [];
session_unset();

// Hapus cookie session jika aktif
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

// Hancurkan session
session_destroy();

header('Location: login.php');
exit;
