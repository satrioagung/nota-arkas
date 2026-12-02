@props([
    'paginator' => null,
])

@if ($paginator && $paginator->hasPages())
    <div {{ $attributes->merge(['class' => 'flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between']) }}>
        <p class="text-xs text-slate-500">
            Menampilkan
            <span class="font-medium text-slate-700">{{ $paginator->firstItem() ?? 0 }}</span>
            sampai
            <span class="font-medium text-slate-700">{{ $paginator->lastItem() ?? 0 }}</span>
            dari
            <span class="font-medium text-slate-700">{{ $paginator->total() }}</span>
            data
        </p>

        <nav class="inline-flex items-center gap-1" aria-label="Navigasi halaman">
            @if ($paginator->onFirstPage())
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-300">
                    <x-ui.icon name="chevron-left" class="h-4 w-4" />
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50">
                    <x-ui.icon name="chevron-left" class="h-4 w-4" />
                </a>
            @endif

            @foreach ($paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2)) as $page => $url)
                @if ($page == $paginator->currentPage())
                    <span class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg bg-indigo-600 px-2.5 text-xs font-semibold text-white">
                        {{ $page }}
                    </span>
                @else
                    <a href="{{ $url }}" class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-600 hover:bg-slate-50">
                        {{ $page }}
                    </a>
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50">
                    <x-ui.icon name="chevron-right" class="h-4 w-4" />
                </a>
            @else
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-300">
                    <x-ui.icon name="chevron-right" class="h-4 w-4" />
                </span>
            @endif
        </nav>
    </div>
@else
    <div {{ $attributes->merge(['class' => 'flex items-center justify-between text-xs text-slate-500']) }}>
        <span>Menampilkan 0 data</span>
        <div class="inline-flex items-center gap-1">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-300">
                <x-ui.icon name="chevron-left" class="h-4 w-4" />
            </span>
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-300">
                <x-ui.icon name="chevron-right" class="h-4 w-4" />
            </span>
        </div>
    </div>
@endif
