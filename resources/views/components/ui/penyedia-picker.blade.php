@props([
    'catalog' => [],
    'currentId' => null,
    'currentNama' => null,
    'currentTipe' => null,
    'onSelectExpr' => '',
    'placeholder' => '— Pilih Penyedia (Toko) —',
    'widthClass' => 'w-full',
])

<div
    x-data="{
        open: false,
        query: '',
        showPerorangan: false,
        selectedId: @js($currentId),
        selectedName: @js($currentNama ?: $placeholder),
        selectedTipe: @js($currentTipe ?: ''),
        catalog: @js($catalog),
        get filtered() {
            const q = this.query.trim().toLowerCase();
            return this.catalog.filter((item) => {
                const isCurrentPerorangan = item.tipe === 'perorangan' && Number(item.id) === Number(this.selectedId);
                const allowedByType = item.tipe === 'toko' || this.showPerorangan || (isCurrentPerorangan && q === '');

                if (!allowedByType) {
                    return false;
                }

                if (!q) {
                    return true;
                }

                return (item.nama && item.nama.toLowerCase().includes(q))
                    || (item.owner && item.owner.toLowerCase().includes(q))
                    || (item.deskripsi && item.deskripsi.toLowerCase().includes(q));
            });
        },
        choose(item) {
            this.selectedId = item ? item.id : null;
            this.selectedName = item ? item.nama : @js($placeholder);
            this.selectedTipe = item ? item.tipe : '';
            this.open = false;
            this.query = '';
            {!! $onSelectExpr !!}
        }
    }"
    x-on:click.outside="open = false"
    class="relative {{ $widthClass }}"
>
    <button
        type="button"
        x-on:click="open = !open; if (open) { $nextTick(() => $refs.searchBox?.focus()); }"
        class="flex h-8 w-full items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-2.5 text-left text-xs transition-colors hover:border-slate-300"
    >
        <span class="flex min-w-0 items-center gap-1.5">
            <span
                x-show="selectedTipe"
                x-text="selectedTipe === 'perorangan' ? 'Honor' : 'Toko'"
                :class="selectedTipe === 'perorangan' ? 'bg-indigo-50 text-indigo-700' : 'bg-sky-50 text-sky-700'"
                class="shrink-0 rounded px-1.5 py-0.5 text-[10px] font-semibold"
            ></span>
            <span class="truncate font-medium text-slate-800" x-text="selectedName"></span>
        </span>
        <x-ui.icon name="chevrons-up-down" class="h-3.5 w-3.5 shrink-0 text-slate-400" />
    </button>

    <div
        x-show="open"
        x-cloak
        class="absolute left-0 z-40 mt-1 w-72 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg"
    >
        <div class="mb-1.5">
            <input
                x-ref="searchBox"
                x-model="query"
                type="text"
                placeholder="Ketik nama toko atau pemilik..."
                class="h-8 w-full rounded-lg border border-slate-200 px-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none"
            >
        </div>

        <div class="max-h-52 divide-y divide-slate-50 overflow-y-auto">
            <button
                type="button"
                x-on:click="choose(null)"
                class="flex w-full items-center justify-between rounded-md px-2.5 py-1.5 text-left text-xs text-slate-500 hover:bg-slate-50"
            >
                <span>— Kosongkan Penyedia —</span>
            </button>

            <template x-for="item in filtered" :key="item.id">
                <button
                    type="button"
                    x-on:click="choose(item)"
                    :class="Number(selectedId) === Number(item.id) ? 'bg-indigo-50/70 text-indigo-800' : 'text-slate-700 hover:bg-slate-50'"
                    class="flex w-full items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-left text-xs"
                >
                    <div class="min-w-0">
                        <p class="truncate font-medium" x-text="item.nama"></p>
                        <p class="truncate text-[10px] text-slate-400" x-text="item.owner ? 'Pemilik: ' + item.owner : (item.deskripsi || (item.tipe === 'perorangan' ? 'Perorangan (Honor)' : 'Toko'))"></p>
                    </div>
                    <span
                        x-text="item.tipe === 'perorangan' ? 'Perorangan' : 'Toko'"
                        :class="item.tipe === 'perorangan' ? 'bg-indigo-100 text-indigo-700' : 'bg-sky-100 text-sky-700'"
                        class="shrink-0 rounded px-1.5 py-0.5 text-[10px] font-semibold"
                    ></span>
                </button>
            </template>

            <div x-show="filtered.length === 0" class="px-2.5 py-3 text-center text-xs text-slate-400">
                Tidak ada penyedia toko yang cocok.
            </div>
        </div>

        {{-- Toggle manual opsional FR-7 --}}
        <div class="mt-1.5 border-t border-slate-100 px-2 pt-1.5 pb-0.5">
            <label class="flex cursor-pointer items-center gap-2 text-[11px] font-medium text-slate-600 select-none">
                <input
                    type="checkbox"
                    x-model="showPerorangan"
                    class="h-3.5 w-3.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                >
                <span>Tampilkan Perorangan (Honor)</span>
            </label>
        </div>
    </div>
</div>
