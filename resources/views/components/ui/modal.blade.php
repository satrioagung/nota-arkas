@props([
    'name' => null,
    'title' => null,
    'subtitle' => null,
    'maxWidth' => 'lg',
    'show' => false,
])

@php
    $maxWidths = [
        'sm' => 'sm:max-w-sm',
        'md' => 'sm:max-w-md',
        'lg' => 'sm:max-w-lg',
        'xl' => 'sm:max-w-xl',
        '2xl' => 'sm:max-w-2xl',
        '3xl' => 'sm:max-w-3xl',
    ];
    $widthClass = $maxWidths[$maxWidth] ?? $maxWidths['lg'];
    $wireModel = $attributes->wire('model')->value();
@endphp

<div
    @if ($wireModel)
        x-data="{ open: $wire.entangle('{{ $wireModel }}') }"
    @else
        x-data="{ open: @js((bool) $show) }"
    @endif
    @if ($name)
        x-on:open-modal.window="if ($event.detail === '{{ $name }}' || $event.detail?.name === '{{ $name }}') open = true"
        x-on:close-modal.window="if (!$event.detail || $event.detail === '{{ $name }}' || $event.detail?.name === '{{ $name }}') open = false"
    @endif
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 isolate overflow-y-auto px-4 py-6 sm:px-0"
    role="dialog"
    aria-modal="true"
    {{ $attributes->whereDoesntStartWith('wire:model') }}
>
    <div
        x-show="open"
        x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        x-on:click="open = false"
        class="fixed inset-0 z-0 bg-slate-900/50"
    ></div>

    <div class="relative z-10 flex min-h-full items-center justify-center p-2">
        <div
            x-show="open"
            x-transition:enter="ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-2 sm:scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
            x-transition:leave="ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
            x-transition:leave-end="opacity-0 translate-y-2 sm:scale-95"
            x-on:click.stop
            class="relative w-full {{ $widthClass }} transform-gpu overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl"
        >
            @if ($title || isset($header))
                <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
                    @isset($header)
                        {{ $header }}
                    @else
                        <div>
                            <h3 class="text-base font-semibold text-slate-900">{{ $title }}</h3>
                            @if ($subtitle)
                                <p class="mt-0.5 text-xs text-slate-500">{{ $subtitle }}</p>
                            @endif
                        </div>
                    @endisset

                    <button
                        type="button"
                        x-on:click="open = false"
                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus:outline-none"
                        aria-label="Tutup"
                    >
                        <x-ui.icon name="x" class="h-4 w-4" />
                    </button>
                </div>
            @endif

            <div class="px-5 py-4">
                {{ $slot }}
            </div>

            @isset($footer)
                <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/70 px-5 py-3">
                    {{ $footer }}
                </div>
            @endisset
        </div>
    </div>
</div>
