<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Energy Meter IoT — Aula Pascasarjana UNINUS</title>
    <link rel="icon" type="image/png" href="{{ asset('images/LOGO_UNINUS.png') }}">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Font Inter & JetBrains Mono -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">
    <!-- Konfigurasi Tailwind & CSS custom -->
    <script src="{{ asset('js/tailwind-config.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
</head>
<body class="bg-slate-950 text-slate-300 antialiased min-h-screen flex flex-col">

    <!-- Container Toast Notifikasi (Pojok Kanan Bawah) -->
    <div id="toast-container" class="fixed bottom-4 right-4 left-4 sm:left-auto sm:bottom-5 sm:right-5 z-[100] flex flex-col gap-2.5 sm:max-w-sm w-auto sm:w-full pointer-events-none"></div>

    <!-- Modal Peringatan Tegangan di Tengah Layar (Center Modal untuk Overvoltage & Anomali) -->
    <div id="voltage-center-modal" class="fixed inset-x-0 top-0 z-[90] hidden items-start justify-center p-3 sm:p-5 pt-24 sm:pt-24 pointer-events-none" role="dialog" aria-modal="true" aria-labelledby="center-modal-title">
        <div id="center-modal-card" class="modal-pop w-full max-w-md rounded-2xl bg-white border-2 border-rose-500 shadow-2xl overflow-hidden my-auto">
            <!-- Header Modal -->
            <div id="center-modal-header" class="px-4 py-3.5 sm:px-5 sm:py-4 bg-rose-600 text-white flex items-center justify-between gap-2.5">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span id="center-modal-icon" class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="10"/><path stroke-linecap="round" d="M12 8v4m0 4h.01"/>
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <p id="center-modal-badge" class="text-[10px] font-mono font-bold uppercase tracking-widest text-rose-100 truncate">
                            ALARM LOOPING AKTIF
                        </p>
                        <h3 id="center-modal-title" class="text-sm sm:text-base font-bold leading-snug break-words">
                            Peringatan Tegangan Kritis
                        </h3>
                    </div>
                </div>
                <span id="center-modal-loop-badge" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] sm:text-[11px] font-mono font-bold bg-white/20 text-white animate-pulse shrink-0">
                    <span class="w-2 h-2 rounded-full bg-white"></span>
                    LOOPING
                </span>
            </div>

            <!-- Isi Modal -->
            <div class="p-4 sm:p-5 space-y-4">
                <p id="center-modal-desc" class="text-xs sm:text-sm text-slate-700 leading-relaxed">
                    Peringatan simulasi dashboard; perangkat IoT belum terhubung.
                </p>

                <!-- Pembacaan Parameter Saat Ini -->
                <div class="grid grid-cols-3 gap-2 sm:gap-2.5 bg-slate-50 border border-slate-200/90 rounded-xl p-2.5 sm:p-3 text-center">
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase text-slate-400">Voltage</p>
                        <p id="modal-val-voltage" class="text-sm sm:text-base font-bold font-mono text-rose-600 mt-0.5 truncate">--.- V</p>
                    </div>
                    <div class="border-x border-slate-200 px-1 min-w-0">
                        <p class="text-[10px] font-semibold uppercase text-slate-400">Current</p>
                        <p id="modal-val-current" class="text-sm sm:text-base font-bold font-mono text-slate-800 mt-0.5 truncate">--.-- A</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase text-slate-400">Power</p>
                        <p id="modal-val-power" class="text-sm sm:text-base font-bold font-mono text-slate-800 mt-0.5 truncate">--- W</p>
                    </div>
                </div>

                <!-- Tombol Aksi di Dalam Center Modal -->
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 pt-1">
                    <button id="btn-modal-mute" onclick="stopLoopingAlarm(true)" class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-full text-xs font-bold bg-slate-800 hover:bg-slate-900 text-white shadow-xs transition-colors">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5L6 9H2v6h4l5 4V5zM23 9l-6 6M17 9l6 6"/>
                        </svg>
                        <span>Matikan Alarm &amp; Tutup</span>
                    </button>
                    <button id="btn-modal-normal" onclick="recoverToNormal()" class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-full text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition-colors">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>Kembali Normal</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Header Ringkas -->
    <header id="site-header" class="bg-gradient-to-r from-emerald-950 via-emerald-800 to-teal-700 sticky top-0 z-30 shadow-lg border-b border-emerald-700/60">
        <button id="btn-menu" type="button" onclick="toggleHeaderMenu()" aria-label="Buka menu kontrol" class="items-center justify-center w-9 h-9 rounded-xl bg-white/15 hover:bg-white/25 text-white shadow-md transition-colors">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
        <div class="w-[96%] sm:w-full max-w-[1440px] mx-auto px-3 sm:px-5 lg:px-6 py-3 sm:py-3.5 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-3">

            <!-- Judul & Status Koneksi -->
            <div class="header-title flex items-start sm:items-center gap-3 min-w-0">
                <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl bg-white flex items-center justify-center shrink-0 shadow-md p-1">
                    <img src="{{ asset('images/LOGO_UNINUS.png') }}" alt="Logo Universitas Islam Nusantara" class="w-full h-full object-contain"
                        onerror="this.replaceWith(Object.assign(document.createElement('span'),{textContent:'UNINUS',className:'text-[10px] font-extrabold text-emerald-900 tracking-tight'}))">
                </div>
                <div class="min-w-0">
                    <h1 class="text-sm sm:text-base lg:text-lg font-bold text-white tracking-tight leading-snug drop-shadow-sm">
                        Smart Energy Meter IoT Aula Pascasarjana UNINUS
                    </h1>
                    <div class="header-meta flex items-center gap-1.5 sm:gap-2 text-[11px] sm:text-xs text-emerald-50 mt-0.5 flex-wrap">
                        <span class="font-medium text-white">PZEM-004T &amp; ESP32</span>
                        <span class="text-slate-300">|</span>
                        <span class="inline-flex items-center gap-1.5 font-semibold text-amber-100" id="data-source-label" title="Data masih simulasi lokal; belum terhubung ke perangkat IoT.">
                            <span class="w-2 h-2 rounded-full bg-amber-300"></span>
                            SIMULASI • IoT belum terhubung
                        </span>
                        <span class="text-slate-300">•</span>
                        <span>Update: <strong id="last-updated" class="font-mono text-white">--:--:--</strong></span>
                    </div>
                </div>
            </div>

            <!-- Tombol Simulasi Kondisi & Toggle Alarm Web -->
            <div class="header-controls flex items-center gap-2 flex-wrap w-full xl:w-auto justify-between sm:justify-start xl:justify-end">
                <div class="mode-switch grid grid-cols-2 sm:inline-flex items-center gap-1 bg-slate-900/70 backdrop-blur p-1 rounded-2xl border border-emerald-400/30 shadow-md w-full sm:w-auto">
                    <button id="btn-normal" onclick="setMode('normal')" class="px-3 py-2 sm:py-1.5 rounded-full text-xs font-semibold bg-emerald-600 text-white shadow-2xs transition-colors text-center">
                        Normal
                    </button>
                    <button id="btn-warning" onclick="setMode('warning')" class="px-3 py-2 sm:py-1.5 rounded-full text-xs font-semibold text-slate-300 hover:bg-white/10 hover:text-white transition-colors text-center">
                        Beban Tinggi
                    </button>
                    <button id="btn-overvoltage" onclick="setMode('overvoltage')" class="px-3 py-2 sm:py-1.5 rounded-full text-xs font-semibold text-slate-300 hover:bg-white/10 hover:text-white transition-colors text-center">
                        Overvoltage (&gt;235V)
                    </button>
                    <button id="btn-anomaly" onclick="setMode('anomaly')" class="px-3 py-2 sm:py-1.5 rounded-full text-xs font-semibold text-slate-300 hover:bg-white/10 hover:text-white transition-colors text-center">
                        Anomali / Trip (&lt;190V)
                    </button>
                </div>

                <div class="alarm-group flex items-center gap-1 p-1 rounded-full w-full sm:w-auto justify-end bg-slate-900/70 border border-emerald-400/30">
                    <button id="btn-sound" onclick="toggleSound()" class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-full border-0 bg-transparent hover:bg-white hover:text-slate-900 text-xs font-semibold text-slate-200 transition-colors" title="Aktifkan/Matikan Bunyi Alarm Web">
                        <span id="sound-icon-wrap" class="text-emerald-600 shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5L6 9H2v6h4l5 4V5zM15.54 8.46a5 5 0 010 7.07M19.07 4.93a10 10 0 010 14.14"/>
                            </svg>
                        </span>
                        <span id="label-sound">Alarm Web: ON</span>
                    </button>

                    <!-- Tombol Cepat Hentikan Alarm Looping (Muncul saat alarm looping aktif) -->
                    <button id="btn-stop-loop" onclick="stopLoopingAlarm(true)" class="hidden items-center justify-center gap-1.5 px-3.5 py-2 rounded-full bg-rose-500 hover:bg-rose-600 text-white text-xs font-bold shadow-md animate-pulse transition-colors shrink-0" title="Hentikan bunyi alarm looping & getaran">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <rect x="6" y="6" width="12" height="12" rx="2"/>
                        </svg>
                        <span>Stop Alarm Loop</span>
                    </button>
                </div>
            </div>
        </div>
    </header>
    <div id="menu-backdrop" onclick="toggleHeaderMenu()"></div>

    <!-- Konten Utama -->
    <main class="flex-1 w-[96%] sm:w-full max-w-[1440px] mx-auto px-3 sm:px-5 lg:px-6 py-4 sm:py-5 space-y-4 sm:space-y-5">

        <!-- Section 1: 4 KPI Cards + 1 Kartu Estimasi Biaya Listrik -->
        <section aria-label="Parameter Pemantauan Utama" class="space-y-4">
            <div class="grid grid-cols-1 xs:grid-cols-2 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 sm:gap-4">

                <!-- KPI 1: Voltage -->
                <div id="card-voltage" class="glass-panel p-4 sm:p-5 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Voltage</p>
                        <span id="badge-voltage" class="text-[11px] font-bold px-2.5 py-1 rounded-full shadow-[0_3px_0_rgba(0,0,0,0.5),inset_0_1px_0_rgba(255,255,255,0.55)] ring-1 ring-inset ring-white/30 bg-emerald-50 text-emerald-700 shrink-0">Stabil</span>
                    </div>
                    <p id="val-voltage" class="text-2xl sm:text-3xl font-bold font-mono text-uninus-navy mt-2">
                        220.5 <span class="text-sm font-sans font-semibold text-slate-500">V</span>
                    </p>
                        <p class="text-[11px] text-slate-400 mt-2">Rata-rata tegangan fasa R/S/T</p>
                </div>

                <!-- KPI 2: Current -->
                <div id="card-current" class="glass-panel p-4 sm:p-5 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Current</p>
                        <span id="badge-current" class="text-[11px] font-bold px-2.5 py-1 rounded-full shadow-[0_3px_0_rgba(0,0,0,0.5),inset_0_1px_0_rgba(255,255,255,0.55)] ring-1 ring-inset ring-white/30 bg-slate-800 text-slate-200 shrink-0">Normal</span>
                    </div>
                    <p id="val-current" class="text-2xl sm:text-3xl font-bold font-mono text-uninus-navy mt-2">
                        2.35 <span class="text-sm font-sans font-semibold text-slate-500">A</span>
                    </p>
                    <p class="text-[11px] text-slate-400 mt-2">Jumlah arus fasa R + S + T</p>
                </div>

                <!-- KPI 3: Active Power -->
                <div id="card-power" class="glass-panel p-4 sm:p-5 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Active Power</p>
                        <span id="val-power-kw" class="text-xs font-mono font-bold text-white bg-emerald-600 px-3 py-1 rounded-full shrink-0 shadow-[0_3px_0_#065f46,inset_0_1px_0_rgba(255,255,255,0.35)]">0.51 kW</span>
                    </div>
                    <p id="val-power" class="text-2xl sm:text-3xl font-bold font-mono text-uninus-navy mt-2">
                        508 <span class="text-sm font-sans font-semibold text-slate-500">W</span>
                    </p>
                    <p class="text-[11px] text-slate-400 mt-2">Frekuensi <span id="val-freq" class="font-mono text-slate-600">50.0 Hz</span> • PF rata-rata <span id="val-pf" class="font-mono text-slate-600">0.98</span></p>
                </div>

                <!-- KPI 4: Energy (kWh) + Reset Sesi -->
                <div id="card-energy" class="glass-panel p-4 sm:p-5 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Energy</p>
                        <button onclick="resetEnergySession()" class="text-[11px] font-bold text-white bg-emerald-600 hover:bg-emerald-500 px-3 py-1 rounded-full transition-all shrink-0 shadow-[0_3px_0_#065f46,inset_0_1px_0_rgba(255,255,255,0.35)] active:translate-y-[2px] active:shadow-[0_1px_0_#065f46]" title="Reset akumulasi energi sesi ke 0.00 kWh">
                            Reset Sesi
                        </button>
                    </div>
                    <p id="val-energy" class="text-2xl sm:text-3xl font-bold font-mono text-uninus-navy mt-2">
                        12.50 <span class="text-sm font-sans font-semibold text-slate-500">kWh</span>
                    </p>
                    <p class="text-[11px] text-slate-400 mt-2">Akumulasi pemakaian energi</p>
                </div>

            </div>

            <section aria-labelledby="phase-monitor-title" class="space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-1">
                    <div>
                        <h2 id="phase-monitor-title" class="text-sm sm:text-base font-bold text-uninus-navy">Pemantauan Tiga Fasa</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Nilai per fasa R, S, dan T • data simulasi lokal, bukan pembacaan perangkat</p>
                    </div>
                    <span class="text-[11px] text-slate-400">Pembaruan simulasi setiap 2,5 detik • batas alarm masih demo</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <article id="phase-card-r" class="glass-panel p-4 min-w-0" data-tone="normal">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Fasa R</h3>
                            <span id="phase-r-status" class="text-[10px] font-bold px-2 py-1 rounded-full bg-emerald-500/15 text-emerald-300">SIMULASI</span>
                        </div>
                        <dl class="grid grid-cols-3 gap-2 mt-3 text-center">
                            <div><dt class="text-[10px] text-slate-400">Tegangan</dt><dd id="phase-r-voltage" class="text-sm font-mono font-bold text-uninus-navy mt-1">220.5 V</dd></div>
                            <div><dt class="text-[10px] text-slate-400">Arus</dt><dd id="phase-r-current" class="text-sm font-mono font-bold text-uninus-navy mt-1">2.35 A</dd></div>
                            <div><dt class="text-[10px] text-slate-400">Daya</dt><dd id="phase-r-power" class="text-sm font-mono font-bold text-uninus-navy mt-1">508 W</dd></div>
                        </dl>
                    </article>
                    <article id="phase-card-s" class="glass-panel p-4 min-w-0" data-tone="normal">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Fasa S</h3>
                            <span id="phase-s-status" class="text-[10px] font-bold px-2 py-1 rounded-full bg-emerald-500/15 text-emerald-300">SIMULASI</span>
                        </div>
                        <dl class="grid grid-cols-3 gap-2 mt-3 text-center">
                            <div><dt class="text-[10px] text-slate-400">Tegangan</dt><dd id="phase-s-voltage" class="text-sm font-mono font-bold text-uninus-navy mt-1">219.8 V</dd></div>
                            <div><dt class="text-[10px] text-slate-400">Arus</dt><dd id="phase-s-current" class="text-sm font-mono font-bold text-uninus-navy mt-1">2.30 A</dd></div>
                            <div><dt class="text-[10px] text-slate-400">Daya</dt><dd id="phase-s-power" class="text-sm font-mono font-bold text-uninus-navy mt-1">490 W</dd></div>
                        </dl>
                    </article>
                    <article id="phase-card-t" class="glass-panel p-4 min-w-0" data-tone="normal">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Fasa T</h3>
                            <span id="phase-t-status" class="text-[10px] font-bold px-2 py-1 rounded-full bg-emerald-500/15 text-emerald-300">SIMULASI</span>
                        </div>
                        <dl class="grid grid-cols-3 gap-2 mt-3 text-center">
                            <div><dt class="text-[10px] text-slate-400">Tegangan</dt><dd id="phase-t-voltage" class="text-sm font-mono font-bold text-uninus-navy mt-1">221.0 V</dd></div>
                            <div><dt class="text-[10px] text-slate-400">Arus</dt><dd id="phase-t-current" class="text-sm font-mono font-bold text-uninus-navy mt-1">2.42 A</dd></div>
                            <div><dt class="text-[10px] text-slate-400">Daya</dt><dd id="phase-t-power" class="text-sm font-mono font-bold text-uninus-navy mt-1">520 W</dd></div>
                        </dl>
                    </article>
                </div>
            </section>

            <!-- Kartu Estimasi Biaya Listrik (Tarif Konstan Rp 1.444,70/kWh) -->
            <div class="bg-gradient-to-r from-emerald-950 via-emerald-900 to-teal-950 text-white rounded-3xl p-4 sm:p-5 shadow-md border border-emerald-800/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-xs font-bold uppercase tracking-wider text-emerald-300">Estimasi Biaya Listrik (Simulasi)</span>
                        <span class="text-[11px] font-mono bg-white/10 text-emerald-200 px-2.5 py-0.5 rounded-md">
                            Tarif Konstan: Rp 1.444,70/kWh
                        </span>
                    </div>
                    <div class="mt-2 flex flex-col sm:flex-row sm:items-baseline gap-2 sm:gap-4 flex-wrap">
                        <p id="val-cost" class="text-2xl sm:text-3xl font-bold font-mono text-white">Rp 18.059</p>
                        <p id="val-cost-formula" class="text-xs font-mono text-emerald-200 bg-white/10 px-2.5 py-1 rounded-lg break-all sm:break-normal">
                            12.50 kWh × Rp 1.444,70 = Rp 18.059
                        </p>
                    </div>
                </div>
                <p class="text-xs text-slate-300 lg:max-w-md leading-relaxed border-t lg:border-t-0 lg:border-l border-white/15 pt-3 lg:pt-0 lg:pl-5">
                    Estimasi memakai <span class="font-mono text-white">Energy (kWh) × Rp 1.444,70</span>. Peringatan tegangan pada mode ini hanya skenario demo; batas aktual perlu dikonfirmasi tim Elektro.
                </p>
            </div>
        </section>

        <!-- Section 2: Grafik Monitoring Real-Time (HTML5 Canvas 2D Native) -->
        <section id="chart-panel" class="glass-panel p-4 sm:p-5">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-4 border-b border-slate-100">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-sm sm:text-base lg:text-lg font-bold text-uninus-navy">Grafik Simulasi Daya &amp; Tegangan</h2>
                        <span id="stream-badge" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-500/15 text-red-300 border border-red-500/60">
                            <span class="w-1.5 h-1.5 rounded-full bg-red-500 animate-ping"></span>
                            LIVE
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5">Visualisasi simulasi daya total tiga fasa dan tegangan rata-rata. Belum terhubung ke sensor.</p>
                </div>

                <!-- Legenda & Tombol Pause/Resume -->
                <div class="flex items-center justify-between sm:justify-end gap-3 sm:gap-4 flex-wrap">
                    <div class="flex items-center gap-3 text-xs font-medium text-slate-600">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="w-3 h-3 rounded-xs bg-emerald-600 inline-block"></span>
                            Daya Total R/S/T (W)
                        </span>
                        <span class="inline-flex items-center gap-1.5">
                            <span class="w-4 border-t-2 border-dashed border-slate-300 inline-block"></span>
                            Tegangan Rata-rata (V)
                        </span>
                    </div>

                    <button id="btn-stream" onclick="toggleStream()" class="inline-flex items-center gap-1.5 px-3.5 py-2 sm:py-1.5 rounded-full text-xs font-semibold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 transition-colors shrink-0">
                        <span id="stream-icon">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                <rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/>
                            </svg>
                        </span>
                        <span id="stream-label">Pause</span>
                    </button>
                </div>
            </div>

            <!-- Kontainer Canvas Responsif (Tinggi menyesuaikan breakpoint HP, tablet, & laptop 16:9 / 16:10) -->
            <div id="chart-wrapper" class="relative w-full h-56 sm:h-64 lg:h-60 mt-4">
                <canvas id="realtimeCanvas" class="w-full h-full block"></canvas>
            </div>
        </section>

        <!-- Section 3: Sistem Peringatan & Log Kejadian Web (Selalu Terlihat) -->
        <section id="status-panel" class="glass-panel p-4 sm:p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-sm sm:text-base lg:text-lg font-bold text-uninus-navy">Status &amp; Peringatan Sistem Web</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Kontrol skenario simulasi, alarm web, dan riwayat kejadian (bukan deteksi sensor aktual)</p>
                </div>

                <div class="flex items-center gap-2 self-stretch sm:self-auto shrink-0">
                    <button onclick="clearLogs()" class="flex-1 sm:flex-initial px-3.5 py-2 rounded-full text-xs font-semibold text-slate-200 bg-slate-800 hover:bg-slate-700 transition-colors">
                        Bersihkan Log
                    </button>
                    <button onclick="testWebAlert()" class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-full text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition-all active:scale-95">
                        <svg class="w-4 h-4 text-amber-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 01-3.46 0"/>
                        </svg>
                        <span>Uji Peringatan Web</span>
                    </button>
                </div>
            </div>

            <!-- Kotak Status Permanen (Berubah warna & pesan sesuai kondisi sistem) -->
            <div id="status-alert-box" class="p-3.5 sm:p-4 rounded-xl border border-emerald-200 bg-emerald-50/80 text-emerald-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition-all">
                <div class="flex items-start sm:items-center gap-3 min-w-0">
                    <div id="status-alert-icon" class="w-9 h-9 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <p id="status-alert-title" class="text-xs sm:text-sm font-bold text-emerald-900">
                            Simulasi normal — data belum berasal dari perangkat IoT
                        </p>
                        <p id="status-alert-desc" class="text-xs text-emerald-700 mt-0.5">
                            Nilai yang ditampilkan adalah data simulasi untuk demonstrasi dashboard.
                        </p>
                    </div>
                </div>
                <span id="status-alert-tag" class="self-start sm:self-center text-[11px] font-mono font-bold px-2.5 py-1 rounded-md bg-emerald-600 text-white shrink-0">
                    NORMAL
                </span>
            </div>

            <!-- Daftar Riwayat Peringatan & Log -->
            <div>
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Riwayat Peringatan &amp; Log Kejadian</h3>
                    <span id="log-count" class="text-[11px] font-mono text-slate-400">0 catatan</span>
                </div>
                <div class="border border-slate-200/80 rounded-xl overflow-hidden">
                    <div class="max-h-56 overflow-y-auto divide-y divide-slate-100" id="log-list">
                        <!-- Diisi dinamis oleh JS -->
                    </div>
                </div>
            </div>
        </section>

    </main>

    <!-- Footer -->
    <footer class="bg-slate-950 border-t border-slate-800 mt-auto">
        <div class="w-[96%] sm:w-full max-w-[1440px] mx-auto px-3 sm:px-5 lg:px-6 py-3.5 flex flex-col sm:flex-row items-center justify-between gap-1 text-center sm:text-left text-xs text-slate-500">
            <span>Design and Implementation of an IoT-Based Smart Energy Meter for Real-Time Energy Monitoring at the Postgraduate Building  <strong class="text-uninus-navy">Aula Pascasarjana UNINUS</strong></span>
            <span class="font-mono text-[11px] text-slate-400">Dashboard simulasi • Integrasi IoT disiapkan</span>
        </div>
    </footer>
    <!-- JavaScript: simulasi real-time, grafik canvas, Web Audio API -->
    <script src="{{ asset('js/dashboard.js') }}"></script>
    <script src="{{ asset('js/live.js') }}"></script>
</body>
</html>
