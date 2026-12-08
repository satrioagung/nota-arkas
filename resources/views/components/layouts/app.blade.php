@props([
    'title' => 'Dashboard',
    'breadcrumbs' => [],
])

@php
    $navItems = [
        [
            'label' => 'Dashboard',
            'route' => 'dashboard',
            'pattern' => 'dashboard',
            'icon' => 'layout-dashboard',
        ],
        [
            'label' => 'Lembaga',
            'route' => 'lembaga.index',
            'pattern' => ['lembaga.*', 'arkas.*'],
            'icon' => 'building-2',
        ],
        [
            'label' => 'Penyedia',
            'route' => 'master-data.index',
            'pattern' => 'master-data.*',
            'icon' => 'store',
        ],
        [
            'label' => 'Transaksi',
            'route' => 'transaksi.index',
            'pattern' => 'transaksi.*',
            'icon' => 'receipt-text',
        ],
        [
            'label' => 'Buku Kas',
            'route' => 'buku-kas.index',
            'pattern' => 'buku-kas.*',
            'icon' => 'book-open-text',
        ],
        [
            'label' => 'Dokumen',
            'route' => 'dokumen.index',
            'pattern' => 'dokumen.*',
            'icon' => 'file-text',
        ],
        [
            'label' => 'Pengaturan',
            'route' => 'pengaturan.index',
            'pattern' => 'pengaturan.*',
            'icon' => 'settings',
        ],
        [
            'label' => 'Backup & Restore',
            'route' => 'backup.index',
            'pattern' => 'backup.*',
            'icon' => 'archive',
        ],
    ];
@endphp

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
<body
    class="h-full bg-slate-50 text-slate-900 antialiased"
    x-data="{
        sidebarOpen: false,
        sidebarCollapsed: (() => {
            try { return localStorage.getItem('sidebar_collapsed') === 'true'; } catch (e) { return false; }
        })(),
        toggleDesktopSidebar() {
            this.sidebarCollapsed = ! this.sidebarCollapsed;
            try { localStorage.setItem('sidebar_collapsed', this.sidebarCollapsed ? 'true' : 'false'); } catch (e) {}
        }
    }"
>
    <div class="flex min-h-full">
        {{-- Mobile Sidebar Backdrop --}}
        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition:enter="transition-opacity ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            x-on:click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden"
        ></div>

        {{-- Sidebar --}}
        <aside
            :class="[
                sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
                sidebarCollapsed ? 'lg:w-0 lg:overflow-hidden lg:border-r-0 lg:opacity-0 lg:pointer-events-none' : 'lg:w-64'
            ]"
            class="fixed inset-y-0 left-0 z-50 flex w-64 shrink-0 flex-col border-r border-slate-200/80 bg-white transition-all duration-200 ease-out lg:static"
        >
            {{-- Brand --}}
            <div class="flex h-16 min-w-[16rem] items-center justify-between border-b border-slate-100 px-5">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-600 text-white shadow-xs">
                        <x-ui.icon name="file-spreadsheet" class="h-5 w-5" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold tracking-tight text-slate-900">BKP &amp; Nota</p>
                        <p class="truncate text-[11px] font-medium text-slate-400">ARKAS Manager</p>
                    </div>
                </a>

                <div class="flex items-center gap-1">
                    <button
                        type="button"
                        x-on:click="toggleDesktopSidebar()"
                        class="hidden rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 lg:inline-flex"
                        title="Tutup sidebar"
                        aria-label="Tutup sidebar"
                    >
                        <x-ui.icon name="panel-left-close" class="h-4 w-4" />
                    </button>

                    <button
                        type="button"
                        x-on:click="sidebarOpen = false"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 lg:hidden"
                        aria-label="Tutup menu"
                    >
                        <x-ui.icon name="x" class="h-4 w-4" />
                    </button>
                </div>
            </div>

            {{-- Navigation --}}
            <nav class="min-w-[16rem] flex-1 space-y-1 overflow-y-auto px-3 py-4" aria-label="Menu utama">
                <p class="px-3 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                    Menu Utama
                </p>

                @foreach ($navItems as $item)
                    @php
                        $isActive = request()->routeIs($item['pattern']);
                    @endphp
                    <a
                        href="{{ route($item['route']) }}"
                        @class([
                            'group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                            'bg-indigo-50 text-indigo-700' => $isActive,
                            'text-slate-600 hover:bg-slate-50 hover:text-slate-900' => ! $isActive,
                        ])
                    >
                        <x-ui.icon
                            :name="$item['icon']"
                            @class([
                                'h-4 w-4 transition-colors',
                                'text-indigo-600' => $isActive,
                                'text-slate-400 group-hover:text-slate-600' => ! $isActive,
                            ])
                        />
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endforeach
            </nav>

            {{-- Local Mode Footer --}}
            <div class="min-w-[16rem] border-t border-slate-100 p-3">
                <div class="rounded-lg border border-slate-200/70 bg-slate-50/70 px-3 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            Mode Lokal
                        </span>
                        <span class="text-[11px] text-slate-400">SQLite</span>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-500">
                        Zona waktu WIB • {{ now()->format('d/m/Y') }}
                    </p>
                </div>
            </div>
        </aside>

        {{-- Content Shell --}}
        <div class="flex min-w-0 flex-1 flex-col">
            {{-- Header --}}
            <header class="sticky top-0 z-30 flex h-16 shrink-0 items-center justify-between gap-4 border-b border-slate-200/80 bg-white px-4 sm:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button
                        type="button"
                        x-on:click="sidebarOpen = true"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 lg:hidden"
                        aria-label="Buka menu navigasi"
                    >
                        <x-ui.icon name="menu" class="h-4 w-4" />
                    </button>

                    <button
                        type="button"
                        x-on:click="toggleDesktopSidebar()"
                        class="hidden h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 lg:inline-flex"
                        :title="sidebarCollapsed ? 'Buka sidebar' : 'Tutup sidebar'"
                        :aria-label="sidebarCollapsed ? 'Buka sidebar' : 'Tutup sidebar'"
                    >
                        <x-ui.icon name="panel-left" class="h-4 w-4" />
                    </button>

                    <div class="min-w-0">
                        <x-ui.breadcrumb :items="$breadcrumbs" />
                    </div>
                </div>

                {{-- Right Header Controls: Active Institution Switcher, Notification Area & User Menu --}}
                <div class="flex items-center gap-2 sm:gap-3">
                    <livewire:components.institution-switcher />

                    {{-- Notification Area --}}
                    <x-ui.dropdown align="right" width="w-72">
                        <x-slot:trigger>
                            <button
                                type="button"
                                class="relative inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition-colors hover:bg-slate-50 hover:text-slate-900"
                                aria-label="Notifikasi"
                            >
                                <x-ui.icon name="bell" class="h-4 w-4" />
                            </button>
                        </x-slot:trigger>

                        <div class="border-b border-slate-100 px-3.5 py-2">
                            <p class="text-xs font-semibold text-slate-900">Notifikasi</p>
                        </div>
                        <div class="px-3.5 py-5 text-center">
                            <p class="text-xs font-medium text-slate-700">Belum ada notifikasi baru</p>
                            <p class="mt-0.5 text-[11px] text-slate-400">Aktivitas sinkronisasi dan dokumen akan muncul di sini.</p>
                        </div>
                    </x-ui.dropdown>

                    {{-- User Menu --}}
                    @php
                        $authUser = auth()->user();
                        $initials = $authUser
                            ? collect(explode(' ', trim($authUser->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('')
                            : 'OP';
                    @endphp
                    <x-ui.dropdown align="right" width="w-60">
                        <x-slot:trigger>
                            <button
                                type="button"
                                class="inline-flex items-center gap-2.5 rounded-lg border border-slate-200 bg-white py-1.5 pl-2 pr-3 text-left transition-colors hover:bg-slate-50"
                            >
                                <span class="flex h-6 w-6 items-center justify-center rounded-md bg-indigo-50 text-xs font-semibold text-indigo-700">
                                    {{ $initials ?: 'OP' }}
                                </span>
                                <span class="hidden max-w-[140px] truncate text-xs font-medium text-slate-700 sm:inline">
                                    {{ $authUser?->name ?? 'Operator Lokal' }}
                                </span>
                                <x-ui.icon name="chevron-down" class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </x-slot:trigger>

                        <div class="border-b border-slate-100 px-3.5 py-2">
                            <p class="truncate text-xs font-semibold text-slate-900">{{ $authUser?->name ?? 'Operator Sekolah' }}</p>
                            <p class="truncate text-[11px] text-slate-400">{{ $authUser?->email ?? 'Instalasi Lokal Multi-Lembaga' }}</p>
                        </div>

                        <div class="py-1">
                            <x-ui.dropdown-item href="{{ route('lembaga.index') }}" icon="building-2">
                                Kelola Lembaga
                            </x-ui.dropdown-item>
                            <x-ui.dropdown-item href="{{ route('pengaturan.index') }}" icon="settings">
                                Pengaturan Aplikasi
                            </x-ui.dropdown-item>
                            <form method="POST" action="{{ route('logout') }}" class="border-t border-slate-100 mt-1 pt-1">
                                @csrf
                                <button
                                    type="submit"
                                    class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-xs font-medium text-rose-600 transition-colors hover:bg-rose-50"
                                >
                                    <x-ui.icon name="log-out" class="h-3.5 w-3.5" />
                                    <span>Keluar (Logout)</span>
                                </button>
                            </form>
                        </div>
                    </x-ui.dropdown>
                </div>
            </header>

            {{-- Main Content --}}
            <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-7xl space-y-6">
                    @if (isset($header) || $title)
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            @isset($header)
                                {{ $header }}
                            @else
                                <div>
                                    <h1 class="text-xl font-semibold tracking-tight text-slate-900">{{ $title }}</h1>
                                    @isset($subtitle)
                                        <p class="mt-0.5 text-sm text-slate-500">{{ $subtitle }}</p>
                                    @endisset
                                </div>
                            @endisset

                            @isset($actions)
                                <div class="flex flex-wrap items-center gap-2">
                                    {{ $actions }}
                                </div>
                            @endisset
                        </div>
                    @endif

                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>

    <x-ui.toast />

    @if (session('toast'))
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                window.toast(@js(session('toast.message')), @js(session('toast.type', 'info')), @js(session('toast.title')));
            });
        </script>
    @endif

    @livewireScripts
    @stack('scripts')
</body>
</html>
