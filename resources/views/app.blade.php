<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }

            /* Custom Glass Effect Fallbacks & Glow Animation */
            .glass-panel {
                background: rgba(255, 255, 255, 0.45);
                backdrop-filter: blur(25px) saturate(180%);
                -webkit-backdrop-filter: blur(25px) saturate(180%);
                border: 1px solid rgba(255, 255, 255, 0.5);
            }

            .dark .glass-panel {
                background: rgba(18, 24, 38, 0.55);
                backdrop-filter: blur(25px) saturate(180%);
                -webkit-backdrop-filter: blur(25px) saturate(180%);
                border: 1px solid rgba(255, 255, 255, 0.1);
            }

            .glass-pill {
                background: rgba(255, 255, 255, 0.3);
                backdrop-filter: blur(12px);
                -webkit-backdrop-filter: blur(12px);
                border: 1px solid rgba(255, 255, 255, 0.4);
            }

            .dark .glass-pill {
                background: rgba(255, 255, 255, 0.07);
                backdrop-filter: blur(12px);
                -webkit-backdrop-filter: blur(12px);
                border: 1px solid rgba(255, 255, 255, 0.12);
            }

            @keyframes blob {
                0%, 100% { transform: translate(0px, 0px) scale(1); }
                33% { transform: translate(30px, -50px) scale(1.1); }
                66% { transform: translate(-20px, 20px) scale(0.9); }
            }

            .animate-blob {
                animation: blob 10s infinite ease-in-out;
            }

            .animation-delay-2000 {
                animation-delay: 2s;
            }

            .animation-delay-4000 {
                animation-delay: 4s;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        <!-- Tailwind CSS CDN -->
        <script src="https://cdn.tailwindcss.com"></script>
        <script>
            tailwind.config = {
                darkMode: 'class',
            }
        </script>

        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }} - Under Development</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased text-slate-900 dark:text-slate-100 min-h-screen flex flex-col justify-between relative overflow-hidden bg-slate-50 dark:bg-slate-950 selection:bg-indigo-500 selection:text-white">
        
        {{-- Sembunyikan Inertia App utama selama masa pengembangan --}}
        {{-- <x-inertia::app /> --}}

        <!-- Ambient Background Glows (Memberikan efek gradien transparan khas iOS/macOS) -->
        <div class="absolute top-0 -left-20 w-96 h-96 bg-purple-500/30 dark:bg-purple-600/20 rounded-full filter blur-3xl opacity-70 animate-blob pointer-events-none"></div>
        <div class="absolute top-1/3 -right-20 w-96 h-96 bg-blue-500/30 dark:bg-blue-600/20 rounded-full filter blur-3xl opacity-70 animate-blob animation-delay-2000 pointer-events-none"></div>
        <div class="absolute -bottom-20 left-1/3 w-96 h-96 bg-pink-500/30 dark:bg-indigo-600/20 rounded-full filter blur-3xl opacity-70 animate-blob animation-delay-4000 pointer-events-none"></div>

        <!-- Header / Navigation Bar Transparent Floating -->
        <header class="w-full max-w-5xl mx-auto px-6 pt-6 z-10">
            <div class="glass-pill rounded-full px-6 py-3 flex justify-between items-center shadow-lg shadow-black/5">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-indigo-500 to-purple-500 flex items-center justify-center font-bold text-white shadow-md shadow-indigo-500/30 text-sm">
                        {{ substr(config('app.name', 'L'), 0, 1) }}
                    </div>
                    <span class="font-semibold tracking-tight text-sm sm:text-base text-slate-800 dark:text-slate-200">{{ config('app.name', 'Laravel') }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span class="text-xs font-medium text-slate-600 dark:text-slate-300">Under Development</span>
                </div>
            </div>
        </header>

        <!-- Main Window Container (macOS App Window Style) -->
        <main class="flex-grow flex items-center justify-center px-4 py-8 z-10">
            <div class="max-w-xl w-full glass-panel rounded-3xl p-6 sm:p-10 shadow-2xl shadow-indigo-500/10 dark:shadow-black/50 relative overflow-hidden transition-all duration-300">
                
                <!-- macOS Traffic Light Buttons -->
                <div class="flex items-center gap-2 mb-8">
                    <div class="w-3 h-3 rounded-full bg-rose-500 border border-rose-600/40 shadow-sm"></div>
                    <div class="w-3 h-3 rounded-full bg-amber-500 border border-amber-600/40 shadow-sm"></div>
                    <div class="w-3 h-3 rounded-full bg-emerald-500 border border-emerald-600/40 shadow-sm"></div>
                </div>

                <!-- Window Content -->
                <div class="text-center space-y-6">
                    
                    <!-- Glass Icon Badge -->
                    <div class="w-20 h-20 mx-auto rounded-3xl glass-pill flex items-center justify-center shadow-inner relative group">
                        <div class="absolute inset-0 rounded-3xl bg-gradient-to-tr from-indigo-500/20 to-pink-500/20 opacity-50 group-hover:opacity-100 transition-opacity"></div>
                        <svg class="w-10 h-10 text-indigo-600 dark:text-indigo-400 relative z-10 transition-transform group-hover:scale-110 duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L5.6 15.12a2 2 0 01-1.077-3.414l.872-.872a2 2 0 000-2.828l-.872-.872A2 2 0 015.6 3.733l2.387.477a6 6 0 003.86-.517l.318-.158a6 6 0 013.86-.517l2.387.477a2 2 0 011.077 3.414l-.872.872a2 2 0 000 2.828l.872.872a2 2 0 01-1.077 3.414z"></path>
                        </svg>
                    </div>

                    <!-- Typography -->
                    <div class="space-y-2">
                        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-800 dark:from-white dark:via-slate-100 dark:to-slate-300 bg-clip-text text-transparent">
                            System Construction
                        </h1>
                        <p class="text-slate-600 dark:text-slate-400 text-sm sm:text-base leading-relaxed max-w-md mx-auto">
                            Platform sedang dalam tahap pengembangan intensif. Kami sedang menyiapkan antarmuka yang lebih baik untuk Anda.
                        </p>
                    </div>

                    <!-- iOS Style Progress Bar -->
                    <div class="glass-pill p-4 rounded-2xl max-w-sm mx-auto space-y-2">
                        <div class="flex justify-between text-xs font-medium text-slate-600 dark:text-slate-400">
                            <span>Status Pengadaan</span>
                            <span class="font-semibold text-indigo-600 dark:text-indigo-400">80%</span>
                        </div>
                        <div class="w-full bg-slate-200/50 dark:bg-slate-700/50 h-2 rounded-full overflow-hidden backdrop-blur-sm">
                            <div class="bg-gradient-to-r from-indigo-500 via-purple-500 to-pink-500 h-full rounded-full transition-all duration-700 shadow-sm" style="width: 80%"></div>
                        </div>
                    </div>

                    <!-- iOS Button Style -->
                    <div class="pt-2">
                        <a href="mailto:admin@example.com" class="inline-flex items-center gap-2 px-6 py-3 rounded-full text-sm font-medium bg-slate-900/90 dark:bg-white/90 hover:bg-slate-900 dark:hover:bg-white text-white dark:text-slate-900 transition-all duration-200 shadow-lg shadow-black/10 active:scale-95 backdrop-blur-md">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 002-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                            </svg>
                            Hubungi Developer
                        </a>
                    </div>

                </div>

            </div>
        </main>

        <!-- Footer -->
        <footer class="w-full max-w-5xl mx-auto px-6 pb-6 text-center text-xs text-slate-500 dark:text-slate-400 z-10">
            <p>&copy; {{ date('Y') }} {{ config('app.name', 'Laravel') }}. macOS / iOS Glass Concept UI.</p>
        </footer>

    </body>
</html>