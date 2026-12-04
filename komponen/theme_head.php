<script>
    if (typeof tailwind !== 'undefined') {
        tailwind.config = { darkMode: 'class' };
    }
    (function () {
        try {
            if (localStorage.getItem('catatan_ojol_theme') === 'dark') {
                document.documentElement.classList.add('dark');
            }
        } catch (e) {
            // Abaikan jika localStorage tidak tersedia
        }
    })();
</script>
<style>
    body,
    .bg-white,
    .bg-gray-50,
    .bg-gray-100,
    input,
    select,
    textarea {
        transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease;
    }

    html.dark {
        color-scheme: dark;
    }

    /* Latar belakang utama */
    html.dark body,
    html.dark .bg-gray-50,
    html.dark .bg-gray-100,
    html.dark .bg-slate-50 {
        background-color: #0f172a !important;
    }

    /* Kartu, navbar, bottom nav, dan permukaan elevasi */
    html.dark .bg-white {
        background-color: #1e293b !important;
    }

    /* Permukaan sekunder di dalam kartu / header / nav */
    html.dark .bg-white .bg-gray-50,
    html.dark .bg-white .bg-slate-50,
    html.dark thead tr.bg-gray-50 {
        background-color: #0f172a !important;
    }

    html.dark .bg-white .bg-gray-100,
    html.dark header .bg-gray-100,
    html.dark nav .bg-gray-100 {
        background-color: #334155 !important;
    }

    /* Hover state yang tetap nyaman di mode gelap */
    html.dark .hover\:bg-gray-50:hover,
    html.dark .hover\:bg-gray-50\/70:hover,
    html.dark .hover\:bg-gray-100:hover,
    html.dark .hover\:bg-gray-200:hover {
        background-color: #334155 !important;
    }

    html.dark .active\:bg-gray-100:active {
        background-color: #475569 !important;
    }

    /* Teks utama & sekunder */
    html.dark body,
    html.dark .text-gray-900,
    html.dark .text-gray-800,
    html.dark .text-slate-900,
    html.dark .text-slate-800 {
        color: #f1f5f9 !important;
    }

    html.dark .text-gray-700,
    html.dark .text-gray-600 {
        color: #cbd5e1 !important;
    }

    html.dark .text-gray-500,
    html.dark .text-gray-400 {
        color: #94a3b8 !important;
    }

    html.dark .hover\:text-gray-900:hover,
    html.dark .hover\:text-gray-700:hover {
        color: #f8fafc !important;
    }

    /* Garis tepi & divider */
    html.dark .border-gray-100,
    html.dark .border-gray-200,
    html.dark .border-gray-300,
    html.dark .divide-gray-100 > :not([hidden]) ~ :not([hidden]),
    html.dark .divide-gray-200 > :not([hidden]) ~ :not([hidden]) {
        border-color: #334155 !important;
    }

    /* Ring tombol + Catat pada bottom nav */
    html.dark .ring-white {
        --tw-ring-color: #1e293b !important;
    }

    /* Input, select, textarea */
    html.dark input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]),
    html.dark select,
    html.dark textarea {
        background-color: #0f172a !important;
        color: #f8fafc !important;
        border-color: #475569 !important;
    }

    html.dark input::placeholder,
    html.dark textarea::placeholder {
        color: #64748b !important;
    }

    /* Kotak & badge aksen hijau / emerald lembut */
    html.dark .bg-green-50,
    html.dark .bg-green-50\/70,
    html.dark .bg-green-50\/80,
    html.dark .bg-green-50\/60,
    html.dark .bg-emerald-50,
    html.dark .bg-emerald-50\/70,
    html.dark .bg-green-100 {
        background-color: rgba(22, 163, 74, 0.16) !important;
    }

    html.dark .border-green-100,
    html.dark .border-green-200,
    html.dark .border-green-300,
    html.dark .border-emerald-100,
    html.dark .border-emerald-200,
    html.dark .border-emerald-200\/80 {
        border-color: rgba(34, 197, 94, 0.35) !important;
    }

    html.dark .text-green-600,
    html.dark .text-green-700,
    html.dark .text-green-800,
    html.dark .text-green-900,
    html.dark .text-emerald-700,
    html.dark .text-emerald-700\/90,
    html.dark .text-emerald-800,
    html.dark .text-emerald-900 {
        color: #86efac !important;
    }

    /* Kotak & badge aksen merah lembut */
    html.dark .bg-red-50,
    html.dark .bg-red-50\/70,
    html.dark .bg-red-100 {
        background-color: rgba(239, 68, 68, 0.16) !important;
    }

    html.dark .border-red-100,
    html.dark .border-red-200 {
        border-color: rgba(248, 113, 113, 0.35) !important;
    }

    html.dark .text-red-500,
    html.dark .text-red-600,
    html.dark .text-red-700 {
        color: #fca5a5 !important;
    }

    /* Kotak & badge aksen amber / kuning lembut */
    html.dark .bg-amber-50,
    html.dark .bg-amber-50\/60,
    html.dark .bg-amber-100,
    html.dark .bg-yellow-50 {
        background-color: rgba(245, 158, 11, 0.16) !important;
    }

    html.dark .border-amber-100,
    html.dark .border-amber-200,
    html.dark .border-amber-200\/70 {
        border-color: rgba(251, 191, 36, 0.35) !important;
    }

    html.dark .text-amber-600,
    html.dark .text-amber-700,
    html.dark .text-amber-800,
    html.dark .text-amber-900 {
        color: #fcd34d !important;
    }

    /* Kotak & badge aksen biru lembut */
    html.dark .bg-blue-50,
    html.dark .bg-blue-50\/60,
    html.dark .bg-blue-50\/70 {
        background-color: rgba(59, 130, 246, 0.16) !important;
    }

    html.dark .border-blue-100,
    html.dark .border-blue-200\/70 {
        border-color: rgba(96, 165, 250, 0.35) !important;
    }

    html.dark .text-blue-600,
    html.dark .text-blue-700,
    html.dark .text-blue-800 {
        color: #93c5fd !important;
    }

    /* Kotak & badge aksen indigo lembut (Mode Pantau Pasangan) */
    html.dark .bg-indigo-50,
    html.dark .bg-indigo-100 {
        background-color: rgba(99, 102, 241, 0.18) !important;
    }

    html.dark .border-indigo-200 {
        border-color: rgba(129, 140, 248, 0.38) !important;
    }

    html.dark .text-indigo-600,
    html.dark .text-indigo-700,
    html.dark .text-indigo-800,
    html.dark .text-indigo-900 {
        color: #c7d2fe !important;
    }

    /* Kotak & badge aksen ungu lembut (Admin) */
    html.dark .bg-purple-50 {
        background-color: rgba(168, 85, 247, 0.18) !important;
    }

    html.dark .border-purple-200 {
        border-color: rgba(192, 132, 252, 0.38) !important;
    }

    html.dark .text-purple-700 {
        color: #d8b4fe !important;
    }

    /* Pastikan teks putih pada tombol & header solid tetap kontras */
    html.dark .text-white,
    html.dark .bg-green-600,
    html.dark .bg-green-700,
    html.dark .bg-red-500,
    html.dark .bg-red-600,
    html.dark .bg-indigo-600,
    html.dark .bg-amber-500 {
        color: #ffffff !important;
    }
</style>
<script>
    (function () {
        function getIsDark() {
            return document.documentElement.classList.contains('dark');
        }

        function syncThemeUI() {
            var isDark = getIsDark();

            document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
                btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
                btn.setAttribute('title', isDark ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap');

                var sunIcon  = btn.querySelector('[data-icon-sun]');
                var moonIcon = btn.querySelector('[data-icon-moon]');
                var lbl      = btn.querySelector('[data-theme-label]');

                if (sunIcon) sunIcon.classList.toggle('hidden', !isDark);
                if (moonIcon) moonIcon.classList.toggle('hidden', isDark);
                if (lbl) lbl.textContent = isDark ? 'Mode Gelap' : 'Mode Terang';
            });

            document.querySelectorAll('[data-theme-choice]').forEach(function (btn) {
                var choice = btn.getAttribute('data-theme-choice');
                var active = (choice === 'dark' && isDark) || (choice === 'light' && !isDark);

                if (active) {
                    btn.className = 'py-2.5 px-3 rounded-xl border border-green-600 bg-green-600 text-white text-xs font-bold shadow-sm transition flex items-center justify-center gap-1.5';
                } else {
                    btn.className = 'py-2.5 px-3 rounded-xl border border-gray-200 bg-gray-50 text-gray-700 hover:bg-gray-100 text-xs font-semibold transition flex items-center justify-center gap-1.5';
                }
            });
        }

        function applyTheme(isDark) {
            if (isDark) {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }

            try {
                localStorage.setItem('catatan_ojol_theme', isDark ? 'dark' : 'light');
            } catch (e) {}

            syncThemeUI();

            window.dispatchEvent(new CustomEvent('catatan-ojol-theme-change', {
                detail: { isDark: isDark }
            }));
        }

        window.setCatatanOjolTheme = function (mode) {
            applyTheme(mode === 'dark');
        };

        window.toggleCatatanOjolTheme = function () {
            applyTheme(!getIsDark());
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', syncThemeUI);
        } else {
            syncThemeUI();
        }
    })();
</script>
