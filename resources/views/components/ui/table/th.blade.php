@props([
    'align' => 'left',
])

@php
    $alignClass = match ($align) {
        'right' => 'text-right',
        'center' => 'text-center',
        default => 'text-left',
    };
@endphp

<th {{ $attributes->merge(['class' => "whitespace-nowrap px-4 py-3 text-xs font-semibold text-slate-500 {$alignClass}"]) }}>
    {{ $slot }}
</th>
