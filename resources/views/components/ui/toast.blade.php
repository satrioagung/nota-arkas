<div
    x-data="{
        toasts: [],
        add(detail) {
            const id = Date.now() + Math.random();
            const type = detail?.type || 'info';
            const title = detail?.title || ({
                success: 'Berhasil',
                error: 'Terjadi Kesalahan',
                warning: 'Peringatan',
                info: 'Informasi',
            }[type] || 'Informasi');
            this.toasts.push({
                id,
                type,
                title,
                message: detail?.message || '',
            });
            setTimeout(() => this.remove(id), detail?.duration || 4000);
        },
        remove(id) {
            this.toasts = this.toasts.filter((t) => t.id !== id);
        },
    }"
    x-on:toast.window="add($event.detail)"
    aria-live="polite"
    class="pointer-events-none fixed right-4 bottom-4 z-50 flex w-full max-w-sm flex-col gap-2 sm:right-6 sm:bottom-6"
>
    <template x-for="item in toasts" :key="item.id">
        <div
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="translate-y-2 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="pointer-events-auto flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-3.5 shadow-lg"
        >
            <div
                class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg"
                :class="{
                    'bg-emerald-50 text-emerald-600': item.type === 'success',
                    'bg-rose-50 text-rose-600': item.type === 'error',
                    'bg-amber-50 text-amber-600': item.type === 'warning',
                    'bg-indigo-50 text-indigo-600': item.type === 'info',
                }"
            >
                <span class="text-xs font-bold" x-text="item.type === 'success' ? '✓' : item.type === 'error' ? '!' : item.type === 'warning' ? '▲' : 'i'"></span>
            </div>

            <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold text-slate-900" x-text="item.title"></p>
                <p class="mt-0.5 text-xs text-slate-600" x-text="item.message"></p>
            </div>

            <button
                type="button"
                x-on:click="remove(item.id)"
                class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                aria-label="Tutup notifikasi"
            >
                <span class="text-xs">✕</span>
            </button>
        </div>
    </template>
</div>
