@props([
    'striped' => false,
])

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-xl border border-slate-200/80 bg-white']) }}>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200/80 text-left text-sm">
            @isset($head)
                <thead class="bg-slate-50/80 text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        {{ $head }}
                    </tr>
                </thead>
            @endisset

            <tbody @class([
                'divide-y divide-slate-100 bg-white text-slate-700',
                '[&>tr:nth-child(even)]:bg-slate-50/40' => $striped,
            ])>
                {{ $slot }}
            </tbody>
        </table>
    </div>

    @isset($footer)
        <div class="border-t border-slate-100 bg-slate-50/50 px-4 py-3">
            {{ $footer }}
        </div>
    @endisset
</div>
