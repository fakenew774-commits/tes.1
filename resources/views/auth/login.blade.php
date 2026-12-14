<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login • Smart Energy Meter UNINUS</title>
    <link rel="icon" type="image/png" href="{{ asset('images/LOGO_UNINUS.png') }}">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
</head>
<body class="bg-slate-950 text-slate-200 min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-sm bg-slate-900 border border-emerald-400/30 rounded-2xl shadow-xl p-6">
        <div class="flex flex-col items-center text-center mb-6">
            <img src="{{ asset('images/LOGO_UNINUS.png') }}" alt="Logo UNINUS" class="w-16 h-16 bg-white rounded-xl p-1 object-contain mb-3">
            <h1 class="font-bold text-white">Smart Energy Meter IoT</h1>
            <p class="text-xs text-slate-400">Aula Pascasarjana UNINUS</p>
        </div>

        @if ($errors->any())
            <div class="mb-4 text-xs rounded-lg bg-rose-500/15 border border-rose-500/50 text-rose-200 p-3">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ url('/login') }}" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="text-xs text-slate-400">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                    class="mt-1 w-full rounded-lg bg-slate-800 border border-slate-700 px-3 py-2 text-sm text-white focus:outline-none focus:border-emerald-500">
            </div>
            <div>
                <label for="password" class="text-xs text-slate-400">Password</label>
                <input id="password" type="password" name="password" required
                    class="mt-1 w-full rounded-lg bg-slate-800 border border-slate-700 px-3 py-2 text-sm text-white focus:outline-none focus:border-emerald-500">
            </div>
            <label class="flex items-center gap-2 text-xs text-slate-400">
                <input type="checkbox" name="remember" class="rounded"> Ingat saya
            </label>
            <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold py-2.5 transition-colors">
                <svg data-icon="login" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M10 17l5-5-5-5m5 5H3m9-9h5a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4h-5"/></svg>
                <span>Masuk</span>
            </button>
        </form>

        <p class="mt-5 text-[11px] text-slate-500 text-center leading-relaxed">
            Admin mengelola perangkat dan penghematan.<br>User memantau dan menerima alert.
        </p>
    </div>
</body>
</html>
