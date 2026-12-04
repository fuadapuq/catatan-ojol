<?php
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$isPasangan  = (($_SESSION['user_role'] ?? '') === 'pasangan');

$isBeranda = ($currentPage === 'index.php');
$isCatat   = ($currentPage === 'catat.php');
$isRekap   = ($currentPage === 'rekap.php');
$isProfil  = ($currentPage === 'profil.php');
?>
    </div><!-- End Main Mobile Container -->

    <!-- Bottom Navigation -->
    <nav class="fixed bottom-0 left-0 right-0 z-50" aria-label="Navigasi Utama">
        <div class="max-w-md mx-auto bg-white border-t border-gray-200 px-2 pt-1.5 pb-2 shadow-[0_-2px_10px_rgba(0,0,0,0.04)]">
            <div class="grid <?= $isPasangan ? 'grid-cols-3 items-center' : 'grid-cols-4 items-end' ?>">
                <!-- 1. Beranda -->
                <a href="index.php" class="flex flex-col items-center justify-center py-1 transition <?= $isBeranda ? 'text-green-600' : 'text-gray-500 hover:text-gray-700' ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="<?= $isBeranda ? '2.2' : '1.8' ?>">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5M5.25 9.75V19.5a1.5 1.5 0 001.5 1.5h3.75v-5.25a1.5 1.5 0 011.5-1.5h0a1.5 1.5 0 011.5 1.5V21h3.75a1.5 1.5 0 001.5-1.5V9.75" />
                    </svg>
                    <span class="text-[11px] mt-1 <?= $isBeranda ? 'font-semibold' : 'font-medium' ?>">Beranda</span>
                </a>

                <?php if (!$isPasangan): ?>
                    <!-- 2. Catat (Tombol Menonjol + Khusus Driver) -->
                    <a href="catat.php" class="flex flex-col items-center justify-center py-1 group <?= $isCatat ? 'text-green-600' : 'text-gray-500 hover:text-green-600' ?>">
                        <span class="flex items-center justify-center w-12 h-12 -mt-6 rounded-full shadow-md ring-4 ring-white transition <?= $isCatat ? 'bg-green-700 text-white' : 'bg-green-600 group-hover:bg-green-700 text-white' ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                        </span>
                        <span class="text-[11px] mt-1 <?= $isCatat ? 'font-semibold text-green-600' : 'font-medium' ?>">Catat</span>
                    </a>
                <?php endif; ?>

                <!-- 3. Rekap -->
                <a href="rekap.php" class="flex flex-col items-center justify-center py-1 transition <?= $isRekap ? 'text-green-600' : 'text-gray-500 hover:text-gray-700' ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="<?= $isRekap ? '2.2' : '1.8' ?>">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z" />
                    </svg>
                    <span class="text-[11px] mt-1 <?= $isRekap ? 'font-semibold' : 'font-medium' ?>">Rekap</span>
                </a>

                <!-- 4. Profil -->
                <a href="profil.php" class="flex flex-col items-center justify-center py-1 transition <?= $isProfil ? 'text-green-600' : 'text-gray-500 hover:text-gray-700' ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="<?= $isProfil ? '2.2' : '1.8' ?>">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                    </svg>
                    <span class="text-[11px] mt-1 <?= $isProfil ? 'font-semibold' : 'font-medium' ?>">Profil</span>
                </a>
            </div>
        </div>
    </nav>
</body>
</html>
