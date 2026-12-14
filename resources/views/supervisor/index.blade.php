<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pengaturan • Smart Energy Meter</title>
    <link rel="icon" type="image/png" href="{{ asset('images/LOGO_UNINUS.png') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3 focus:text-emerald-900 focus:shadow-lg">Lewati ke konten utama</a>

    <header class="bg-emerald-800 text-white">
        <div class="max-w-5xl mx-auto px-4 py-3 flex items-center justify-between gap-3">
            <p class="font-bold text-sm truncate">Smart Energy • Aula Pascasarjana</p>
            <nav aria-label="Navigasi akun" class="flex items-center gap-2 text-xs shrink-0">
                <a href="{{ route('operator.index') }}" class="inline-flex min-h-11 items-center gap-2 px-3 py-2 rounded-full bg-white/15 hover:bg-white/25 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                    <svg data-icon="back" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m0 0 7 7m-7-7 7-7"/></svg>
                    <span>Kembali ke Operator</span>
                </a>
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

    <main id="main-content" aria-labelledby="page-title" class="max-w-5xl mx-auto p-4 sm:p-5 md:p-6 space-y-6">
        @php
            $fields = [
                'contract_power_w' => [
                    'label' => 'Batas daya kontrak (W)',
                    'min' => 100,
                    'max' => 100000,
                    'hint' => 'Rentang 100 sampai 100.000 W.',
                ],
                'tarif_per_kwh' => [
                    'label' => 'Tarif (Rp/kWh)',
                    'min' => 0,
                    'max' => null,
                    'hint' => 'Masukkan tarif energi yang berlaku; nilai tidak boleh negatif.',
                ],
                'overvoltage_v' => [
                    'label' => 'Batas tegangan atas (V)',
                    'min' => 200,
                    'max' => 300,
                    'hint' => 'Rentang 200 sampai 300 V dan harus di atas batas tegangan bawah.',
                ],
                'undervoltage_v' => [
                    'label' => 'Batas tegangan bawah (V)',
                    'min' => 100,
                    'max' => 230,
                    'hint' => 'Rentang 100 sampai 230 V dan harus di bawah batas tegangan atas.',
                ],
                'warn_pct' => [
                    'label' => 'Waspada mulai (%)',
                    'min' => 50,
                    'max' => 100,
                    'hint' => 'Rentang 50 sampai 100% dari batas daya kontrak.',
                ],
                'shed_p3_pct' => [
                    'label' => 'Matikan P3 mulai (%)',
                    'min' => 50,
                    'max' => 100,
                    'hint' => 'Rentang 50 sampai 100% dari batas daya kontrak.',
                ],
                'shed_p2_pct' => [
                    'label' => 'Matikan P2 mulai (%)',
                    'min' => 50,
                    'max' => 120,
                    'hint' => 'Rentang 50 sampai 120% dari batas daya kontrak.',
                ],
                'restore_pct' => [
                    'label' => 'Pulihkan beban di bawah (%)',
                    'min' => 30,
                    'max' => 100,
                    'hint' => 'Rentang 30 sampai 100% dari batas daya kontrak.',
                ],
            ];
        @endphp

        @if (session('status'))
            <div role="status" aria-live="polite" aria-atomic="true" class="rounded-xl bg-emerald-100 border border-emerald-300 text-emerald-900 text-sm p-4">
                {{ session('status') }}
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" aria-atomic="true" class="rounded-xl bg-rose-100 border border-rose-300 text-rose-900 text-sm p-4">
                <h2 class="font-bold">Pengaturan belum disimpan</h2>
                <p class="mt-1">Periksa kolom berikut, lalu coba simpan kembali:</p>
                <ul class="mt-2 list-disc pl-5">
                    @foreach ($fields as $key => $field)
                        @if ($errors->has($key))
                            <li><a href="#{{ $key }}" class="underline underline-offset-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-800">{{ $field['label'] }}: {{ $errors->first($key) }}</a></li>
                        @endif
                    @endforeach
                </ul>
            </div>
        @endif

        <h1 id="page-title" class="text-2xl sm:text-3xl font-extrabold text-slate-900">Pengaturan Supervisor</h1>

        <section aria-labelledby="settings-heading" class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5">
            <h2 id="settings-heading" class="font-bold text-lg">Batas daya dan proteksi</h2>
            <p id="settings-help" class="text-sm text-slate-600 mt-1 mb-4">
                Persentase dihitung dari batas daya kontrak. Urutan wajib: pemulihan &lt; waspada &lt; P3 &lt; P2.
                Worker mitigasi membaca perubahan sekitar setiap 1 detik; ambang tegangan dapat menunggu cache subscriber hingga 30 detik dan telemetri berikutnya.
                Pastikan nilai disetujui tim Elektro.
            </p>
            <form method="POST" action="{{ route('supervisor.settings') }}" aria-describedby="settings-help" class="grid gap-4 sm:grid-cols-2">
                @csrf
                @foreach ($fields as $key => $field)
                    <div>
                        <label for="{{ $key }}" class="text-sm font-medium text-slate-800">{{ $field['label'] }}</label>
                        <input
                            id="{{ $key }}"
                            type="number"
                            name="{{ $key }}"
                            value="{{ old($key, $settings[$key] ?? '') }}"
                            min="{{ $field['min'] }}"
                            @if ($field['max'] !== null) max="{{ $field['max'] }}" @endif
                            step="0.01"
                            required
                            aria-invalid="{{ $errors->has($key) ? 'true' : 'false' }}"
                            aria-describedby="{{ $key }}-hint{{ $errors->has($key) ? ' ' . $key . '-error' : '' }}"
                            class="mt-1 min-h-11 w-full rounded-lg border px-3 py-2 text-sm {{ $errors->has($key) ? 'border-rose-700' : 'border-slate-300' }} focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700"
                        >
                        <p id="{{ $key }}-hint" class="mt-1 text-xs text-slate-600">{{ $field['hint'] }}</p>
                        @error($key)
                            <p id="{{ $key }}-error" class="mt-1 text-sm font-medium text-rose-800">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
                <div class="sm:col-span-2">
                    <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 px-5 py-2.5 rounded-full bg-emerald-700 hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 text-white text-sm font-bold">
                        <svg data-icon="save" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M5 3h12l4 4v14H3V3h2Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 3v6h10V3M7 21v-7h10v7"/></svg>
                        <span>Simpan pengaturan</span>
                    </button>
                </div>
            </form>
        </section>

        <section aria-labelledby="priority-heading" class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5">
            <h2 id="priority-heading" class="font-bold text-lg">Prioritas beban</h2>
            <p id="priority-help" class="text-sm text-slate-600 mt-1">
                P1 tidak diputus otomatis. Beban P3 diprioritaskan untuk pemutusan lebih awal; P2 menyusul jika beban tetap tinggi. Perubahan memengaruhi mitigasi otomatis.
            </p>
            <ul class="divide-y divide-slate-100 mt-3">
                @foreach ($devices as $device)
                    <li class="py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-sm truncate">{{ $device->name }}</p>
                            <p class="text-xs text-slate-500 font-mono">{{ $device->code }}</p>
                        </div>
                        <form method="POST" action="{{ route('supervisor.priority', $device) }}" class="flex items-center gap-2 shrink-0">
                            @csrf
                            <label for="priority-{{ $device->id }}" class="sr-only">Prioritas untuk {{ $device->name }}</label>
                            <select id="priority-{{ $device->id }}" name="priority" aria-describedby="priority-help" class="min-h-11 rounded-lg border border-slate-300 text-sm px-3 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                                @foreach ([1 => 'P1 Wajib', 2 => 'P2 Penting', 3 => 'P3 Boleh ditunda'] as $value => $label)
                                    <option value="{{ $value }}" @selected($device->priority === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <button type="submit" aria-label="Simpan prioritas {{ $device->name }}" class="inline-flex min-h-11 items-center justify-center gap-2 px-4 rounded-full bg-slate-800 hover:bg-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 text-white text-sm font-bold">
                                <svg data-icon="save" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M5 3h12l4 4v14H3V3h2Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 3v6h10V3M7 21v-7h10v7"/></svg>
                                <span>Simpan</span>
                            </button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>

        <section aria-labelledby="events-heading" class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5">
            <h2 id="events-heading" class="font-bold text-lg">Riwayat proteksi</h2>
            <ul class="divide-y divide-slate-100 mt-3 text-sm">
                @forelse ($events as $event)
                    <li class="py-2.5">
                        <p class="font-semibold">{{ $event->event_type }} • <time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->format('d/m H:i') }}</time></p>
                        <p class="text-slate-600">{{ $event->message }}</p>
                        <p class="text-xs text-slate-600">
                            @if ($event->reset_at)
                                Direset <time datetime="{{ $event->reset_at->toIso8601String() }}">{{ $event->reset_at->format('d/m H:i') }}</time>
                            @else
                                Belum direset
                            @endif
                        </p>
                    </li>
                @empty
                    <li class="py-3 text-slate-600">Belum ada kejadian proteksi.</li>
                @endforelse
            </ul>
        </section>
    </main>
</body>
</html>
