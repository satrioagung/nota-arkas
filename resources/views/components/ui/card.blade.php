@props([
    'title' => null,
    'subtitle' => null,
    'padding' => true,
])

<div {{ $attributes->merge(['class' => 'rounded-xl border border-slate-200/80 bg-white shadow-xs']) }}>
    @if ($title || isset($header) || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            @isset($header)
                {{ $header }}
            @else
                <div class="min-w-0">
                    @if ($title)
                        <h2 class="text-sm font-semibold text-slate-900">{{ $title }}</h2>
                    @endif
                    @if ($subtitle)
                        <p class="mt-0.5 text-xs text-slate-500">{{ $subtitle }}</p>
                    @endif
                </div>
            @endisset

            @isset($actions)
                <div class="flex items-center gap-2">
                    {{ $actions }}
                </div>
            @endisset
        </div>
    @endif

    <div @class(['p-5' => $padding])>
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="border-t border-slate-100 bg-slate-50/50 px-5 py-3 rounded-b-xl">
            {{ $footer }}
        </div>
    @endisset
</div>
