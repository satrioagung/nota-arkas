@props([
    'title' => 'Belum ada data',
    'description' => 'Data akan tampil setelah proses impor atau penambahan data dilakukan.',
    'icon' => 'inbox',
    'compact' => false,
])

<div {{ $attributes->merge([
    'class' => 'flex flex-col items-center justify-center rounded-xl border border-dashed border-slate-200 bg-slate-50/50 text-center '.($compact ? 'px-4 py-8' : 'px-6 py-12'),
]) }}>
    <div class="flex h-11 w-11 items-center justify-center rounded-full bg-white text-slate-400 shadow-xs ring-1 ring-slate-200/80">
        <x-ui.icon :name="$icon" class="h-5 w-5" />
    </div>

    <h3 class="mt-3 text-sm font-semibold text-slate-900">{{ $title }}</h3>

    @if ($description)
        <p class="mt-1 max-w-sm text-xs leading-relaxed text-slate-500">{{ $description }}</p>
    @endif

    @isset($action)
        <div class="mt-4">
            {{ $action }}
        </div>
    @endisset
</div>
