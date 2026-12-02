@props([
    'align' => 'right',
    'width' => 'w-52',
])

@php
    $alignmentClasses = match ($align) {
        'left' => 'left-0 origin-top-left',
        default => 'right-0 origin-top-right',
    };
@endphp

<div x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false" {{ $attributes->merge(['class' => 'relative inline-block text-left']) }}>
    <div x-on:click="open = ! open">
        {{ $trigger }}
    </div>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="transform opacity-0 scale-95"
        x-transition:enter-end="transform opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="transform opacity-100 scale-100"
        x-transition:leave-end="transform opacity-0 scale-95"
        x-on:click="open = false"
        class="absolute z-40 mt-2 {{ $width }} {{ $alignmentClasses }} rounded-xl border border-slate-200 bg-white py-1.5 shadow-lg focus:outline-none"
    >
        {{ $slot }}
    </div>
</div>
