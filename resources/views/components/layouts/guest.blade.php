@props([
    'title' => 'Masuk',
])

<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — {{ config('app.name', 'BKP & Nota Manager') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full bg-slate-50 text-slate-900 antialiased">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-10 sm:px-6 lg:px-8">
        <div class="mb-6 flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm">
                <x-ui.icon name="file-spreadsheet" class="h-5 w-5" />
            </div>
            <div>
                <h1 class="text-base font-bold tracking-tight text-slate-900">BKP &amp; Nota Manager</h1>
                <p class="text-xs text-slate-500">Manajemen SPJ &amp; Sinkronisasi Database ARKAS Lokal</p>
            </div>
        </div>

        <div class="w-full max-w-2xl">
            {{ $slot }}
        </div>

        <p class="mt-6 text-center text-[11px] text-slate-400">
            Mode Lokal • SQLite • Zona waktu Asia/Jakarta
        </p>
    </div>

    <x-ui.toast />
    @livewireScripts
</body>
</html>
