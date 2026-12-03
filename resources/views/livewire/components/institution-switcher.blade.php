<div class="relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
    @if ($isInstitutionLocked)
        <div
            class="inline-flex h-9 max-w-[240px] items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 text-left text-xs font-medium text-slate-700"
            title="{{ $activeInstitution?->name ?? 'Lembaga Aktif' }}"
        >
            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-indigo-50 text-indigo-600">
                <x-ui.icon name="building-2" class="h-3.5 w-3.5" />
            </span>
            <span class="truncate">
                {{ $activeInstitution ? $activeInstitution->name : 'Belum ada lembaga' }}
            </span>
        </div>
    @else
    <button
        type="button"
        x-on:click="open = ! open"
        class="inline-flex h-9 max-w-[240px] items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 text-left text-xs font-medium text-slate-700 transition-colors hover:bg-slate-50"
        aria-label="Pilih lembaga aktif"
    >
        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-indigo-50 text-indigo-600">
            <x-ui.icon name="building-2" class="h-3.5 w-3.5" />
        </span>
        <span class="truncate">
            {{ $activeInstitution ? $activeInstitution->name : 'Belum ada lembaga' }}
        </span>
        <x-ui.icon name="chevrons-up-down" class="h-3.5 w-3.5 shrink-0 text-slate-400" />
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="transform opacity-0 scale-95"
        x-transition:enter-end="transform opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="transform opacity-100 scale-100"
        x-transition:leave-end="transform opacity-0 scale-95"
        class="absolute right-0 z-40 mt-2 w-72 origin-top-right rounded-xl border border-slate-200 bg-white py-1.5 shadow-lg"
    >
        <div class="border-b border-slate-100 px-3.5 py-2">
            <p class="text-xs font-semibold text-slate-900">Lembaga Aktif</p>
            <p class="text-[11px] text-slate-400">Semua data transaksi terisolasi per lembaga.</p>
        </div>

        @if ($institutions->isEmpty())
            <div class="px-3.5 py-4 text-center">
                <p class="text-xs text-slate-500">Belum ada lembaga terdaftar.</p>
            </div>
        @else
            <div class="max-h-64 overflow-y-auto py-1">
                @foreach ($institutions as $item)
                    @php
                        $isCurrent = $item->id === $activeInstitutionId;
                    @endphp
                    <button
                        type="button"
                        wire:click="switchInstitution({{ $item->id }})"
                        x-on:click="open = false"
                        @class([
                            'flex w-full items-center justify-between gap-2 px-3.5 py-2 text-left text-xs transition-colors',
                            'bg-indigo-50/70 text-indigo-700 font-semibold' => $isCurrent,
                            'text-slate-700 hover:bg-slate-50' => ! $isCurrent,
                        ])
                    >
                        <div class="min-w-0">
                            <p class="truncate">{{ $item->name }}</p>
                            <p class="truncate text-[11px] text-slate-400">
                                {{ $item->npsn ? 'NPSN '.$item->npsn : 'Tanpa NPSN' }}
                                @if ($item->education_level)
                                    • {{ $item->education_level }}
                                @endif
                            </p>
                        </div>

                        @if ($isCurrent)
                            <x-ui.icon name="check" class="h-4 w-4 shrink-0 text-indigo-600" />
                        @endif
                    </button>
                @endforeach
            </div>
        @endif

        <div class="border-t border-slate-100 px-2 pt-1.5 pb-0.5">
            <a
                href="{{ route('lembaga.index') }}"
                class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-xs font-medium text-indigo-600 hover:bg-indigo-50"
            >
                <x-ui.icon name="settings-2" class="h-3.5 w-3.5" />
                <span>Kelola Daftar Lembaga</span>
            </a>
        </div>
    </div>
    @endif
</div>
