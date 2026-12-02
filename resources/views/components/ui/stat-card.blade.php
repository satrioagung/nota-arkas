@props([
    'label',
    'value' => '0',
    'description' => null,
    'icon' => 'bar-chart-2',
    'tone' => 'indigo',
])

@php
    $tones = [
        'indigo' => 'bg-indigo-50 text-indigo-600',
        'emerald' => 'bg-emerald-50 text-emerald-600',
        'sky' => 'bg-sky-50 text-sky-600',
        'amber' => 'bg-amber-50 text-amber-600',
        'slate' => 'bg-slate-100 text-slate-600',
    ];
    $iconTone = $tones[$tone] ?? $tones['indigo'];
@endphp

<div {{ $attributes->merge(['class' => 'rounded-xl border border-slate-200/80 bg-white p-5 shadow-xs transition-shadow hover:shadow-sm']) }}>
    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-slate-500">{{ $label }}</p>
            <p class="mt-2 truncate text-2xl font-semibold tracking-tight text-slate-900 tabular-nums">
                {{ $value }}
            </p>
            @if ($description)
                <p class="mt-1.5 text-xs text-slate-500">{{ $description }}</p>
            @endif
        </div>

        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg {{ $iconTone }}">
            <x-ui.icon :name="$icon" class="h-5 w-5" />
        </div>
    </div>
</div>
