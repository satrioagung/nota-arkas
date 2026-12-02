@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'type' => 'text',
    'hint' => null,
    'error' => null,
    'icon' => null,
    'required' => false,
])

@php
    $wireModelValue = collect($attributes->getAttributes())
        ->first(fn ($val, $key) => str_starts_with((string) $key, 'wire:model'));
    $inputId = $id ?? ($name ? 'input-'.$name : ($wireModelValue ? 'input-'.substr(md5((string) $wireModelValue), 0, 8) : ($label ? 'input-'.\Illuminate\Support\Str::slug($label) : null)));
    $hasError = filled($error) || ($name && isset($errors) && $errors->has($name));
    $errorMessage = $error ?? ($name && isset($errors) ? $errors->first($name) : null);
@endphp

<div class="w-full">
    @if ($label)
        <label @if ($inputId) for="{{ $inputId }}" @endif class="mb-1.5 block text-xs font-medium text-slate-700">
            {{ $label }}
            @if ($required)
                <span class="text-rose-500">*</span>
            @endif
        </label>
    @endif

    <div class="relative">
        @if ($icon)
            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                <x-ui.icon :name="$icon" class="h-4 w-4" />
            </div>
        @endif

        <input
            @if ($inputId) id="{{ $inputId }}" @endif
            type="{{ $type }}"
            @if ($name) name="{{ $name }}" @endif
            @if ($required) required @endif
            {{ $attributes->class([
                'block w-full rounded-lg border bg-white text-sm text-slate-900 placeholder:text-slate-400 transition-colors',
                'focus:outline-none focus:ring-2 focus:ring-offset-0',
                'disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-500',
                'h-9 px-3',
                'pl-9' => (bool) $icon,
                'border-rose-300 focus:border-rose-500 focus:ring-rose-500/20' => $hasError,
                'border-slate-200 focus:border-indigo-500 focus:ring-indigo-500/20' => ! $hasError,
            ]) }}
        >
    </div>

    @if ($hasError && $errorMessage)
        <p class="mt-1 text-xs text-rose-600">{{ $errorMessage }}</p>
    @elseif ($hint)
        <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
    @endif
</div>
