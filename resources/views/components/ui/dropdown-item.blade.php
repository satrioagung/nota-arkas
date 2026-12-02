@props([
    'href' => null,
    'icon' => null,
    'danger' => false,
])

@php
    $baseClass = implode(' ', [
        'flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-xs font-medium transition-colors',
        $danger
            ? 'text-rose-600 hover:bg-rose-50'
            : 'text-slate-700 hover:bg-slate-50 hover:text-slate-900',
    ]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $baseClass]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" class="h-4 w-4 text-slate-400" />
        @endif
        <span>{{ $slot }}</span>
    </a>
@else
    <button type="button" {{ $attributes->merge(['class' => $baseClass]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" class="h-4 w-4 {{ $danger ? 'text-rose-500' : 'text-slate-400' }}" />
        @endif
        <span>{{ $slot }}</span>
    </button>
@endif
