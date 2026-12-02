<?php
require_once __DIR__ . '/../config/koneksi.php';

if (empty($_SESSION['user_id'])) {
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

    $loginUrl = ($baseUrl === '' ? '' : $baseUrl) . '/auth/login.php';

    header('Location: ' . $loginUrl);
    exit;
}
