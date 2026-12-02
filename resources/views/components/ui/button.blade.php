@props([
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'icon' => null,
    'iconRight' => null,
    'loading' => false,
])

@php
    $variants = [
        'primary' => 'bg-indigo-600 text-white hover:bg-indigo-700 focus-visible:ring-indigo-500 border-transparent shadow-xs',
        'secondary' => 'bg-white text-slate-700 hover:bg-slate-50 focus-visible:ring-slate-400 border-slate-200 shadow-xs',
        'ghost' => 'bg-transparent text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus-visible:ring-slate-400 border-transparent',
        'danger' => 'bg-rose-600 text-white hover:bg-rose-700 focus-visible:ring-rose-500 border-transparent shadow-xs',
        'success' => 'bg-emerald-600 text-white hover:bg-emerald-700 focus-visible:ring-emerald-500 border-transparent shadow-xs',
    ];

    $sizes = [
        'xs' => 'h-7 px-2.5 text-xs gap-1.5 rounded-md',
        'sm' => 'h-8 px-3 text-xs gap-1.5 rounded-lg',
        'md' => 'h-9 px-3.5 text-sm gap-2 rounded-lg',
        'lg' => 'h-10 px-4 text-sm gap-2 rounded-lg',
    ];

    $classes = implode(' ', [
        'inline-flex items-center justify-center border font-medium transition-colors duration-150',
        'focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-1',
        'disabled:pointer-events-none disabled:opacity-50 cursor-pointer select-none',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
    ]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" class="h-4 w-4" />
        @endif
        <span>{{ $slot }}</span>
        @if ($iconRight)
            <x-ui.icon :name="$iconRight" class="h-4 w-4" />
        @endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }} @disabled($loading || $attributes->get('disabled'))>
        @if ($loading)
            <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
            </svg>
        @elseif ($icon)
            <x-ui.icon :name="$icon" class="h-4 w-4" />
        @endif
        <span>{{ $slot }}</span>
        @if ($iconRight)
            <x-ui.icon :name="$iconRight" class="h-4 w-4" />
        @endif
    </button>
@endif
