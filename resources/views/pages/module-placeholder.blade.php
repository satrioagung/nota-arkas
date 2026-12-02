<x-layouts.app
    :title="$meta['title']"
    :breadcrumbs="[['label' => $meta['title']]]"
>
    <x-slot:subtitle>{{ $meta['subtitle'] }}</x-slot:subtitle>

    <x-ui.card>
        <x-ui.empty-state
            :icon="$meta['icon']"
            :title="'Modul '.$meta['title'].' Belum Diaktifkan'"
            :description="$meta['description']"
        >
            <x-slot:action>
                <x-ui.button href="{{ route('dashboard') }}" variant="secondary" icon="arrow-left">
                    Kembali ke Dashboard
                </x-ui.button>
            </x-slot:action>
        </x-ui.empty-state>
    </x-ui.card>
</x-layouts.app>
