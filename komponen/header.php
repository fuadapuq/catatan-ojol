<?php
$titleText = (isset($page_title) && $page_title !== '')
    ? $page_title . ' - CATATAN OJOL'
    : 'CATATAN OJOL';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#16a34a">
    <title><?= e($titleText) ?></title>
    <link rel="manifest" href="manifest.json">
    <script src="https://cdn.tailwindcss.com"></script>
    <?php require_once __DIR__ . '/theme_head.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-gray-100 text-gray-800 antialiased">
    <div class="max-w-md mx-auto min-h-screen bg-gray-50 pb-24 shadow-sm relative">
