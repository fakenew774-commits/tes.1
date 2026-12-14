<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#065f46">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Operator • Smart Energy Meter</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/LOGO_UNINUS.png') }}">
    @vite(['resources/css/app.css'])
</head>
<body data-role="{{ auth()->user()->role }}" class="bg-slate-100 text-slate-800 min-h-screen">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3 focus:text-emerald-900 focus:shadow-lg">Lewati ke konten utama</a>

    <header class="bg-emerald-800 text-white">
        <div class="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <img src="{{ asset('images/LOGO_UNINUS.png') }}" alt="" class="w-9 h-9 bg-white rounded-lg p-1 object-contain shrink-0">
                <div class="min-w-0">
                    <p class="font-bold text-sm truncate">Smart Energy • Aula Pascasarjana</p>
                    <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs">
                        <p id="conn" role="status" aria-live="polite" class="text-emerald-100">Memeriksa aplikasi...</p>
                        <p id="meter-health" class="text-emerald-100">Memeriksa data meter...</p>
                    </div>
                </div>
            </div>
            <nav aria-label="Navigasi akun" class="flex items-center gap-2 text-xs shrink-0">
                @if (auth()->user()->role === 'supervisor')
                    <a href="{{ route('supervisor.index') }}" class="inline-flex min-h-11 items-center gap-2 px-3 py-2 rounded-full bg-white/15 hover:bg-white/25 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        <svg data-icon="settings" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8.25a3.75 3.75 0 1 0 0 7.5 3.75 3.75 0 0 0 0-7.5Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m19.4 15 .1.1a1.8 1.8 0 0 1-2.55 2.55l-.1-.1a1.8 1.8 0 0 0-3.07 1.27v.28a1.8 1.8 0 0 1-3.6 0v-.15A1.8 1.8 0 0 0 7.1 17.7l-.1.1a1.8 1.8 0 1 1-2.55-2.55l.1-.1A1.8 1.8 0 0 0 3.28 12H3.1a1.8 1.8 0 0 1 0-3.6h.15A1.8 1.8 0 0 0 4.52 5.3l-.1-.1A1.8 1.8 0 0 1 6.97 2.65l.1.1A1.8 1.8 0 0 0 10.15 1.5v-.2a1.8 1.8 0 0 1 3.6 0v.15A1.8 1.8 0 0 0 16.82 2.7l.1-.1a1.8 1.8 0 0 1 2.55 2.55l-.1.1A1.8 1.8 0 0 0 20.65 8.3h.25a1.8 1.8 0 0 1 0 3.6h-.15A1.8 1.8 0 0 0 19.4 15Z"/></svg>
                        <span>Pengaturan</span>
                    </a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-11 items-center gap-2 px-3 py-2 rounded-full bg-rose-600 hover:bg-rose-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        <svg data-icon="logout" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 8.25V5.5A2.5 2.5 0 0 0 13.25 3h-7.5a2.5 2.5 0 0 0-2.5 2.5v13A2.5 2.5 0 0 0 5.75 21h7.5a2.5 2.5 0 0 0 2.5-2.5v-2.75M10 12h11m0 0-4-4m4 4-4 4"/></svg>
                        <span>Keluar</span>
                    </button>
                </form>
            </nav>
        </div>
    </header>

    <main id="main-content" class="max-w-6xl mx-auto p-4 sm:p-5 md:p-6 space-y-5">
        <h1 class="sr-only">Pemantauan energi aula</h1>

        {{-- Kondisi utama --}}
        <section id="hero" class="rounded-3xl p-5 md:p-6 text-white shadow-lg bg-slate-700">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs uppercase tracking-widest opacity-80">Kondisi saat ini</p>
                    <h2 id="hero-title" class="text-2xl sm:text-3xl font-extrabold mt-1">Memeriksa data...</h2>
                    <p id="hero-sub" class="text-sm opacity-90 mt-1"></p>
                </div>
                <p id="hero-percent" class="text-3xl sm:text-4xl font-extrabold font-mono" aria-label="Persentase daya">--%</p>
            </div>
            <div id="hero-progress" class="mt-4 h-3 bg-white/25 rounded-full overflow-hidden" role="progressbar" aria-label="Penggunaan batas daya" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                <div id="hero-bar" class="h-full bg-white rounded-full transition-all duration-500 motion-reduce:transition-none" style="width: 0%"></div>
            </div>
            <p id="hero-updated" class="text-xs opacity-80 mt-2">Persentase dari batas daya kontrak</p>
        </section>

        {{-- Proteksi terkunci --}}
        <section id="protection" role="alert" aria-live="assertive" class="hidden rounded-2xl border-2 border-rose-500 bg-rose-50 p-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <p class="font-bold text-rose-800">Sistem proteksi aktif: beban dikunci</p>
                <p id="protection-note" class="text-sm text-rose-700"></p>
            </div>
            <button id="reset-btn" aria-describedby="protection-note" class="hidden inline-flex min-h-11 items-center justify-center gap-2 px-5 py-2.5 rounded-full bg-rose-600 hover:bg-rose-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-700 text-white font-bold text-sm disabled:cursor-not-allowed disabled:opacity-50">
                <svg data-icon="shield-reset" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 19 6v5c0 4.4-2.8 8.1-7 10-4.2-1.9-7-5.6-7-10V6l7-3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 12a3 3 0 1 1 .9 2.1M9 12v-2m0 2h2"/></svg>
                <span>Periksa &amp; Reset Proteksi</span>
            </button>
        </section>

        @if (auth()->user()->role === 'teknisi')
            <section id="technician-tools" aria-labelledby="technician-tools-title" class="rounded-2xl border border-sky-200 bg-sky-50 p-4 sm:p-5 space-y-3">
                <div>
                    <h2 id="technician-tools-title" class="font-bold text-sky-950">Pemeriksaan teknisi</h2>
                    <p class="text-sm text-sky-900">Ringkasan proteksi, kondisi telemetri, dan riwayat reset. Status meter belum tersedia bukan tanda instalasi aman.</p>
                </div>
                <p id="technician-health" role="status" aria-live="polite" class="text-sm font-semibold text-sky-950">Memeriksa status proteksi dan meter...</p>
                <ul id="technician-events" aria-label="Riwayat kejadian proteksi" class="divide-y divide-sky-200 text-sm">
                    <li class="py-2 text-sky-900">Memuat riwayat proteksi...</li>
                </ul>
            </section>
        @endif

        {{-- Hitung mundur mitigasi --}}
        <section id="countdowns" class="hidden space-y-2"></section>

        {{-- Angka utama --}}
        <section aria-label="Ringkasan energi" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Daya sekarang</p>
                <p class="text-xl sm:text-2xl font-extrabold font-mono mt-1"><span id="kpi-power">--</span> <span class="text-sm font-sans text-slate-500">W</span></p>
                <p id="kpi-contract" class="text-[11px] text-slate-400 mt-1"></p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Tegangan</p>
                <p class="text-xl sm:text-2xl font-extrabold font-mono mt-1"><span id="kpi-voltage">--</span> <span class="text-sm font-sans text-slate-500">V</span></p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Energi terpakai</p>
                <p class="text-xl sm:text-2xl font-extrabold font-mono mt-1"><span id="kpi-energy">--</span> <span class="text-sm font-sans text-slate-500">kWh</span></p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4">
                <p class="text-xs text-slate-500">Perkiraan biaya</p>
                <p id="kpi-cost" class="text-lg sm:text-2xl font-extrabold font-mono mt-1 break-words">--</p>
            </div>
        </section>

        <section class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5" aria-labelledby="trend-title">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 id="trend-title" class="font-bold text-slate-800">Tren daya</h2>
                    <p class="text-xs text-slate-500 mt-1">Rata-rata per menit, 15 menit terakhir</p>
                </div>
                <p id="trend-updated" class="text-xs text-slate-500"></p>
            </div>
            <div id="chart-empty" class="py-10 text-center text-sm text-slate-500">Menunggu data tren...</div>
            <div id="chart-wrap" class="hidden mt-4 overflow-x-auto">
                <svg id="power-chart" viewBox="0 0 800 260" role="img" aria-label="Grafik tren daya 15 menit terakhir" class="w-full min-w-[36rem] h-56"></svg>
            </div>
            <ul aria-label="Legenda tren daya" class="flex flex-wrap gap-x-5 gap-y-2 mt-3 text-xs text-slate-600">
                <li class="flex items-center gap-2"><span class="w-4 border-t-2 border-emerald-600"></span>Daya rata-rata</li>
                <li class="flex items-center gap-2"><span class="w-4 border-t-2 border-dashed border-amber-500"></span>Waspada</li>
                <li class="flex items-center gap-2"><span class="w-4 border-t-2 border-dashed border-orange-600"></span>Mitigasi P3</li>
                <li class="flex items-center gap-2"><span class="w-4 border-t-2 border-dashed border-rose-600"></span>Mitigasi P2</li>
            </ul>
        </section>

        {{-- Perangkat --}}
        <section aria-labelledby="devices-title">
            <h2 id="devices-title" class="font-bold text-slate-700 mb-2">Perangkat</h2>
            <p class="text-xs text-slate-500 mb-3">P1 wajib menyala. P2 penting. P3 boleh dimatikan otomatis saat beban puncak. Label menunjukkan aksi terakhir yang dikonfirmasi ACK, bukan pemantauan relay secara langsung. Jika belum ada ACK, pilih tindakan secara eksplisit.</p>
            <div id="devices" class="grid gap-3 md:grid-cols-2">
                <p class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">Memuat status perangkat...</p>
            </div>
        </section>

        {{-- Peringatan --}}
        <section class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5" aria-labelledby="alerts-title">
            <h2 id="alerts-title" class="font-bold text-slate-700">Peringatan terbaru</h2>
            <ul id="alerts" aria-label="Daftar peringatan terbaru" class="divide-y divide-slate-100 mt-2">
                <li class="py-3 text-sm text-slate-600">Memuat peringatan...</li>
            </ul>
        </section>

        <p id="updated" class="text-xs text-slate-500 text-center"></p>
    </main>

    <div id="toast" role="status" aria-live="polite" aria-atomic="true" class="hidden"></div>
    @if (in_array(auth()->user()->role, ['teknisi', 'supervisor'], true))
        <dialog id="reset-dialog" aria-labelledby="reset-dialog-title" aria-describedby="reset-dialog-description" aria-modal="true" class="w-[calc(100%-2rem)] max-w-lg rounded-2xl p-0 text-slate-800 shadow-2xl backdrop:bg-slate-950/60">
            <div class="space-y-4 p-5 sm:p-6">
                <div>
                    <h2 id="reset-dialog-title" class="text-lg font-bold text-rose-900">Konfirmasi reset proteksi</h2>
                    <p id="reset-dialog-description" class="mt-2 text-sm text-slate-700">Reset akan membuka kembali penguncian proteksi dan beban dapat dinyalakan. Pastikan sumber gangguan telah diperiksa langsung dan instalasi aman; data tegangan saja tidak menggantikan pemeriksaan fisik.</p>
                </div>
                <label for="inspection-confirmed" class="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-950">
                    <input id="inspection-confirmed" type="checkbox" class="mt-1 h-4 w-4 accent-rose-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-700">
                    <span>Saya sudah memeriksa instalasi secara fisik dan memastikan aman sebelum melepas proteksi.</span>
                </label>
                <p id="reset-dialog-error" role="status" aria-live="polite" class="text-sm font-medium text-rose-800"></p>
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button id="cancel-reset" type="button" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full border border-slate-300 px-5 py-2.5 text-sm font-bold text-slate-800 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-700">
                        <svg data-icon="cancel" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="m9 9 6 6m0-6-6 6"/></svg>
                        <span>Batal</span>
                    </button>
                    <button id="confirm-reset" type="button" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-rose-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-rose-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-700 disabled:cursor-not-allowed disabled:opacity-50">
                        <svg data-icon="shield-check" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 19 6v5c0 4.4-2.8 8.1-7 10-4.2-1.9-7-5.6-7-10V6l7-3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/></svg>
                        <span>Saya sudah memeriksa — reset</span>
                    </button>
                </div>
            </div>
        </dialog>
    @endif
    <script src="{{ asset('js/operator.js') }}"></script>
</body>
</html>
