<?php
$adminTitleText = (isset($page_title) && $page_title !== '')
    ? $page_title . ' - Admin CATATAN OJOL'
    : 'Panel Admin - CATATAN OJOL';

$currentAdminPage = basename($_SERVER['PHP_SELF'] ?? '');
$adminNama        = (string) ($_SESSION['user_nama'] ?? 'Administrator');

$navItems = [
    'index.php'      => 'Dashboard',
    'users.php'      => 'Pengguna',
    'categories.php' => 'Kategori',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#16a34a">
    <title><?= e($adminTitleText) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <?php require_once __DIR__ . '/../komponen/theme_head.php'; ?>
</head>
<body class="bg-gray-50 text-gray-800 antialiased min-h-screen flex flex-col">
    <!-- Top Navbar Admin -->
    <header class="bg-white border-b border-gray-200 sticky top-0 z-40 shadow-sm">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="h-16 flex items-center justify-between gap-3">
                <!-- Brand -->
                <a href="index.php" class="flex items-center gap-2.5 min-w-0">
                    <span class="w-9 h-9 rounded-xl bg-green-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm sm:text-base font-bold tracking-tight text-gray-900 truncate">
                            CATATAN OJOL <span class="text-green-600 font-semibold">&mdash; Admin</span>
                        </p>
                    </div>
                </a>

                <!-- Desktop Navigation -->
                <nav class="hidden md:flex items-center gap-1" aria-label="Navigasi Admin">
                    <?php foreach ($navItems as $href => $label): ?>
                        <?php $isActive = ($currentAdminPage === $href); ?>
                        <a
                            href="<?= e($href) ?>"
                            class="px-3.5 py-2 rounded-xl text-sm transition <?= $isActive ? 'bg-green-50 text-green-700 font-semibold' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 font-medium' ?>"
                        >
                            <?= e($label) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <!-- Admin Info, Toggle Tema & Logout -->
                <div class="flex items-center gap-2 shrink-0">
                    <span class="hidden sm:inline-flex items-center gap-1.5 text-xs font-medium text-gray-600 bg-gray-100 px-3 py-1.5 rounded-full max-w-[160px] truncate">
                        <span class="w-2 h-2 rounded-full bg-green-600 shrink-0"></span>
                        <span class="truncate"><?= e($adminNama) ?></span>
                    </span>
                    <button
                        type="button"
                        data-theme-toggle
                        onclick="window.toggleCatatanOjolTheme()"
                        aria-label="Ubah tema terang atau gelap"
                        title="Beralih ke Mode Gelap"
                        class="w-9 h-9 rounded-xl bg-gray-100 hover:bg-gray-200 border border-gray-200 text-gray-700 flex items-center justify-center transition shrink-0"
                    >
                        <svg data-icon-moon xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                        </svg>
                        <svg data-icon-sun xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                        </svg>
                    </button>
                    <a
                        href="../auth/logout.php"
                        onclick="return confirm('Yakin ingin keluar dari Panel Admin?');"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-red-50 hover:bg-red-100 border border-red-200 text-red-600 text-xs sm:text-sm font-semibold px-3 py-2 transition"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                        </svg>
                        <span>Logout</span>
                    </a>
                </div>
            </div>

            <!-- Mobile Navigation -->
            <nav class="md:hidden pb-3 pt-1 grid grid-cols-3 gap-1.5" aria-label="Navigasi Admin Mobile">
                <?php foreach ($navItems as $href => $label): ?>
                    <?php $isActive = ($currentAdminPage === $href); ?>
                    <a
                        href="<?= e($href) ?>"
                        class="text-center py-2 px-2 rounded-xl text-xs transition <?= $isActive ? 'bg-green-600 text-white font-semibold shadow-sm' : 'bg-gray-100 text-gray-600 hover:bg-gray-200 font-medium' ?>"
                    >
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>
    </header>

    <!-- Konten Utama Admin -->
    <main class="max-w-6xl w-full mx-auto px-4 sm:px-6 py-6 flex-1 space-y-6">
