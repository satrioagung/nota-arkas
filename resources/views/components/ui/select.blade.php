@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'options' => [],
    'placeholder' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
])

@php
    $wireModelValue = collect($attributes->getAttributes())
        ->first(fn ($val, $key) => str_starts_with((string) $key, 'wire:model'));
    $selectId = $id ?? ($name ? 'select-'.$name : ($wireModelValue ? 'select-'.substr(md5((string) $wireModelValue), 0, 8) : ($label ? 'select-'.\Illuminate\Support\Str::slug($label) : null)));
    $hasError = filled($error) || ($name && isset($errors) && $errors->has($name));
    $errorMessage = $error ?? ($name && isset($errors) ? $errors->first($name) : null);
@endphp

<div class="w-full">
    @if ($label)
        <label @if ($selectId) for="{{ $selectId }}" @endif class="mb-1.5 block text-xs font-medium text-slate-700">
            {{ $label }}
            @if ($required)
                <span class="text-rose-500">*</span>
            @endif
        </label>
    @endif

    <div class="relative">
        <select
            @if ($selectId) id="{{ $selectId }}" @endif
            @if ($name) name="{{ $name }}" @endif
            @if ($required) required @endif
            {{ $attributes->class([
                'block h-9 w-full appearance-none rounded-lg border bg-white pl-3 pr-9 text-sm text-slate-900 transition-colors',
                'focus:outline-none focus:ring-2 focus:ring-offset-0',
                'disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500',
                'border-rose-300 focus:border-rose-500 focus:ring-rose-500/20' => $hasError,
                'border-slate-200 focus:border-indigo-500 focus:ring-indigo-500/20' => ! $hasError,
            ]) }}
        >
            @if ($placeholder)
                <option value="">{{ $placeholder }}</option>
            @endif

            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
            @endforeach

            {{ $slot }}
        </select>

        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2.5 text-slate-400">
            <x-ui.icon name="chevron-down" class="h-4 w-4" />
        </div>
    </div>

    @if ($hasError && $errorMessage)
        <p class="mt-1 text-xs text-rose-600">{{ $errorMessage }}</p>
    @elseif ($hint)
        <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
    @endif
</div>
