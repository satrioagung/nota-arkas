@props([
    'items' => [],
])

<nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-xs text-slate-500">
    <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-slate-800">
        <x-ui.icon name="home" class="h-3.5 w-3.5" />
        <span>Beranda</span>
    </a>

    @foreach ($items as $item)
        <x-ui.icon name="chevron-right" class="h-3.5 w-3.5 text-slate-300" />
        @if (!empty($item['url']) && !$loop->last)
            <a href="{{ $item['url'] }}" class="hover:text-slate-800">{{ $item['label'] }}</a>
        @else
            <span class="font-medium text-slate-800">{{ $item['label'] }}</span>
        @endif
    @endforeach
</nav>
