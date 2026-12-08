@props([
    'title' => 'Portal Transparansi Sekolah',
    'institution' => null,
])

<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} — Transparansi Publik BOSP</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-full flex-col bg-slate-50 text-slate-900 antialiased">
    {{-- Top Public Banner --}}
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
            <div class="flex items-center gap-3.5">
                @if ($institution?->setting?->logo_path && $institution?->public_slug)
                    <img
                        src="{{ route('publikasi.logo', ['slug' => $institution->public_slug]) }}"
                        alt="Logo {{ $institution->name }}"
                        class="h-11 w-11 rounded-lg border border-slate-200 bg-white object-contain p-1"
                    />
                @else
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white shadow-xs">
                        <x-ui.icon name="school" class="h-5 w-5" />
                    </div>
                @endif
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="truncate text-base font-bold tracking-tight text-slate-900 sm:text-lg">
                            {{ $institution?->name ?? $title }}
                        </h1>
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-200">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                            Transparansi Publik
                        </span>
                    </div>
                    <p class="mt-0.5 text-xs text-slate-500">
                        @if ($institution)
                            {{ $institution->npsn ? 'NPSN '.$institution->npsn : 'NPSN -' }}
                            @if ($institution->education_level)
                                • {{ $institution->education_level }}
                            @endif
                            @if ($institution->address)
                                • {{ $institution->address }}
                            @endif
                        @else
                            Portal Informasi Pengelolaan Dana BOSP Sekolah
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 text-xs text-slate-500">
                <span class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 font-medium">
                    <x-ui.icon name="shield-check" class="h-3.5 w-3.5 text-emerald-600" />
                    Akses Baca Publik
                </span>
            </div>
        </div>
    </header>

    <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-6">
            {{ $slot }}
        </div>
    </main>

    <footer class="border-t border-slate-200 bg-white py-4">
        <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 px-4 text-xs text-slate-500 sm:flex-row sm:px-6 lg:px-8">
            <p>Portal Transparansi Pengelolaan Dana Sekolah • {{ $institution?->name ?? config('app.name') }}</p>
            <p>Diakses {{ now()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
        </div>
    </footer>

    @livewireScripts
    @stack('scripts')
</body>
</html>
