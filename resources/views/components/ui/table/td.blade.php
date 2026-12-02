@props([
    'align' => 'left',
    'numeric' => false,
])

@php
    $alignClass = match ($align) {
        'right' => 'text-right',
        'center' => 'text-center',
        default => 'text-left',
    };
@endphp

<td {{ $attributes->class([
    'px-4 py-3 text-sm text-slate-700 align-middle',
    $alignClass,
    'tabular-nums' => $numeric,
]) }}>
    {{ $slot }}
</td>
