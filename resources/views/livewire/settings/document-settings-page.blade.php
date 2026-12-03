<div class="space-y-6">
    @if ($institution === null)
        <x-ui.card>
            <x-ui.empty-state
                icon="building-2"
                title="Belum ada lembaga aktif"
                description="Pilih atau tambahkan lembaga terlebih dahulu untuk mengatur dokumen dan template PDF."
            >
                <x-slot:action>
                    <x-ui.button href="{{ route('lembaga.index') }}" variant="primary" icon="building-2">
                        Kelola Lembaga
                    </x-ui.button>
                </x-slot:action>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        {{-- Header Info Lembaga Aktif --}}
        <div class="flex flex-col gap-3 rounded-xl border border-slate-200/80 bg-white p-5 shadow-xs sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">{{ $institution->name }}</h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Pengaturan dokumen PDF tersimpan khusus untuk lembaga ini. File stempel &amp; tanda tangan menggunakan PNG transparan pada storage lokal.
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <x-ui.button
                    type="button"
                    variant="secondary"
                    size="sm"
                    icon="eye"
                    wire:click="setTab('preview')"
                >
                    Pratinjau Dokumen
                </x-ui.button>
                <x-ui.button
                    type="button"
                    variant="primary"
                    size="sm"
                    icon="save"
                    wire:click="save"
                >
                    Simpan Pengaturan
                </x-ui.button>
            </div>
        </div>

        {{-- Navigation Tabs --}}
        <div class="rounded-t-xl border border-b-0 border-slate-200/80 bg-white px-2 pt-2">
            <nav class="flex flex-wrap gap-1" aria-label="Tab pengaturan dokumen">
                @php
                    $tabs = [
                        'assets' => ['label' => 'Kop, Stempel & Penanggung Jawab', 'icon' => 'stamp'],
                        'layout' => ['label' => 'Kustomisasi Kertas, Font & Tata Letak', 'icon' => 'sliders-horizontal'],
                        'preview' => ['label' => 'Pratinjau Sebelum Generate', 'icon' => 'file-search'],
                    ];
                @endphp

                @foreach ($tabs as $key => $tab)
                    <button
                        type="button"
                        wire:click="setTab('{{ $key }}')"
                        @class([
                            'inline-flex items-center gap-2 border-b-2 px-4 py-2.5 text-xs font-semibold transition-colors',
                            'border-indigo-600 text-indigo-700' => $activeTab === $key,
                            'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800' => $activeTab !== $key,
                        ])
                    >
                        <x-ui.icon :name="$tab['icon']" class="h-4 w-4" />
                        <span>{{ $tab['label'] }}</span>
                    </button>
                @endforeach
            </nav>
        </div>

        <form wire:submit="save" class="-mt-6 rounded-b-xl border border-slate-200/80 bg-white p-5 shadow-xs space-y-6">
            @if ($activeTab === 'assets')
                {{-- Identitas Penanggung Jawab --}}
                <div class="space-y-4">
                    <h3 class="text-sm font-semibold text-slate-900">Identitas Kepala Sekolah, Bendahara &amp; Tempat</h3>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <x-ui.input wire:model="principal_name" name="principal_name" label="Nama Kepala Sekolah" />
                        <x-ui.input wire:model="principal_nip" name="principal_nip" label="NIP Kepala Sekolah" />
                        <x-ui.input wire:model="city" name="city" label="Kota / Kabupaten Penandatanganan" placeholder="Contoh: Lampung Tengah" />
                        <x-ui.input wire:model="treasurer_name" name="treasurer_name" label="Nama Bendahara" />
                        <x-ui.input wire:model="treasurer_nip" name="treasurer_nip" label="NIP Bendahara" />
                        <x-ui.input wire:model="footer_text" name="footer_text" label="Catatan Footer Opsional" placeholder="Misal: Dicetak otomatis oleh BKP & Nota Manager" />
                    </div>
                </div>

                {{-- Aset Visual Lembaga --}}
                <div class="space-y-4 border-t border-slate-100 pt-5">
                    <h3 class="text-sm font-semibold text-slate-900">Aset Visual Lembaga (Logo, Kop, Stempel &amp; Tanda Tangan)</h3>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                        @php
                            $assetCards = [
                                [
                                    'type' => 'logo',
                                    'model' => 'logo_upload',
                                    'path' => $logo_path,
                                    'title' => 'Logo Sekolah',
                                    'hint' => 'PNG / JPG (ditampilkan pada kop dokumen).',
                                    'accept' => 'image/png,image/jpeg,image/webp',
                                ],
                                [
                                    'type' => 'letterhead',
                                    'model' => 'letterhead_upload',
                                    'path' => $letterhead_path,
                                    'title' => 'Gambar Kop Sekolah (Opsional)',
                                    'hint' => 'Banner kop penuh PNG/JPG jika mode kop "Gambar".',
                                    'accept' => 'image/png,image/jpeg,image/webp',
                                ],
                                [
                                    'type' => 'stamp',
                                    'model' => 'stamp_upload',
                                    'path' => $stamp_path,
                                    'title' => 'Stempel Sekolah (PNG Transparan)',
                                    'hint' => 'Wajib PNG transparan agar overlay rapi di PDF.',
                                    'accept' => 'image/png',
                                ],
                                [
                                    'type' => 'signature',
                                    'model' => 'signature_upload',
                                    'path' => $signature_path,
                                    'title' => 'Tanda Tangan Kepala Sekolah (PNG)',
                                    'hint' => 'PNG transparan tanda tangan Kepala Sekolah.',
                                    'accept' => 'image/png',
                                ],
                                [
                                    'type' => 'treasurer_signature',
                                    'model' => 'treasurer_signature_upload',
                                    'path' => $treasurer_signature_path,
                                    'title' => 'Tanda Tangan Bendahara (PNG)',
                                    'hint' => 'PNG transparan tanda tangan Bendahara.',
                                    'accept' => 'image/png',
                                ],
                            ];
                        @endphp

                        @foreach ($assetCards as $card)
                            <div class="flex flex-col justify-between gap-3 rounded-xl border border-slate-200/80 bg-slate-50/50 p-4">
                                <div class="space-y-1">
                                    <p class="text-xs font-semibold text-slate-900">{{ $card['title'] }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $card['hint'] }}</p>
                                </div>

                                @if ($card['path'])
                                    <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white p-2">
                                        <img
                                            src="{{ route('pengaturan.assets.show', [$institution, $card['type']]) }}?v={{ md5($card['path']) }}"
                                            alt="{{ $card['title'] }}"
                                            class="h-14 w-auto max-w-[160px] object-contain"
                                        >
                                        <x-ui.button
                                            type="button"
                                            variant="ghost"
                                            size="xs"
                                            icon="trash-2"
                                            class="text-rose-600"
                                            wire:click="removeAsset('{{ $card['type'] }}')"
                                        >
                                            Hapus
                                        </x-ui.button>
                                    </div>
                                @else
                                    <div class="flex h-16 items-center justify-center rounded-lg border border-dashed border-slate-300 bg-white/70 text-[11px] text-slate-400">
                                        Belum ada file diunggah
                                    </div>
                                @endif

                                <div>
                                    <input
                                        type="file"
                                        wire:model="{{ $card['model'] }}"
                                        accept="{{ $card['accept'] }}"
                                        class="block w-full text-xs text-slate-600 file:mr-2.5 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100"
                                    >
                                    @error($card['model'])
                                        <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($activeTab === 'layout')
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <div class="space-y-4">
                        <h3 class="text-sm font-semibold text-slate-900">Ukuran Kertas, Orientasi &amp; Margin (mm)</h3>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <x-ui.select
                                wire:model.live="paper_size"
                                name="paper_size"
                                label="Ukuran Kertas"
                                :options="['A4' => 'A4 (210 × 297 mm)', 'F4' => 'F4 / Folio (215 × 330 mm)']"
                            />
                            <x-ui.select
                                wire:model.live="paper_orientation"
                                name="paper_orientation"
                                label="Orientasi BKP &amp; Nota"
                                :options="['portrait' => 'Portrait', 'landscape' => 'Landscape']"
                            />
                            <x-ui.select
                                wire:model.live="photo_orientation"
                                name="photo_orientation"
                                label="Orientasi Hal. Foto"
                                :options="['portrait' => 'Portrait', 'landscape' => 'Landscape']"
                            />
                        </div>

                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <x-ui.input wire:model="margin_top" name="margin_top" type="number" min="5" max="40" label="Margin Atas" />
                            <x-ui.input wire:model="margin_right" name="margin_right" type="number" min="5" max="40" label="Margin Kanan" />
                            <x-ui.input wire:model="margin_bottom" name="margin_bottom" type="number" min="5" max="40" label="Margin Bawah" />
                            <x-ui.input wire:model="margin_left" name="margin_left" type="number" min="5" max="40" label="Margin Kiri" />
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <x-ui.select
                                wire:model.live="font_family"
                                name="font_family"
                                label="Jenis Font PDF"
                                :options="[
                                    'dejavusans' => 'Sans Serif (DejaVu Sans)',
                                    'dejavuserif' => 'Serif Resmi (DejaVu Serif)',
                                    'dejavusansmono' => 'Monospace (Nota Mesin)',
                                ]"
                            />
                            <x-ui.input wire:model.live="font_size" name="font_size" type="number" min="8" max="14" label="Ukuran Font (pt)" />
                            <x-ui.select
                                wire:model.live="element_spacing"
                                name="element_spacing"
                                label="Jarak Antar Elemen"
                                :options="[
                                    'compact' => 'Rapat (Compact)',
                                    'normal' => 'Standar (Normal)',
                                    'spacious' => 'Lega (Spacious)',
                                ]"
                            />
                        </div>
                    </div>

                    <div class="space-y-4">
                        <h3 class="text-sm font-semibold text-slate-900">Posisi Elemen &amp; Gaya Nota</h3>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <x-ui.select
                                wire:model.live="letterhead_mode"
                                name="letterhead_mode"
                                label="Mode Kop Sekolah"
                                :options="[
                                    'auto' => 'Teks Lembaga + Logo',
                                    'image' => 'Gambar Banner Kop Lengkap',
                                ]"
                            />
                            <x-ui.select
                                wire:model.live="kop_position"
                                name="kop_position"
                                label="Posisi Kop &amp; Logo"
                                :options="[
                                    'center' => 'Rata Tengah (Logo Kiri)',
                                    'left' => 'Rata Kiri (Logo Kiri)',
                                    'banner' => 'Banner Penuh',
                                ]"
                            />
                            <x-ui.select
                                wire:model.live="signature_position"
                                name="signature_position"
                                label="Posisi Tanda Tangan"
                                :options="[
                                    'split' => 'Kepsek Kiri — Bendahara Kanan',
                                    'swapped' => 'Bendahara Kiri — Kepsek Kanan',
                                    'right_only' => 'Bendahara Kanan Saja',
                                ]"
                            />
                            <x-ui.select
                                wire:model.live="stamp_position"
                                name="stamp_position"
                                label="Posisi Stempel Sekolah"
                                :options="[
                                    'left' => 'Area TTD Kiri',
                                    'center' => 'Tengah Antar TTD',
                                    'right' => 'Area TTD Kanan',
                                ]"
                            />
                        </div>

                        <x-ui.select
                            wire:model.live="nota_style"
                            name="nota_style"
                            label="Gaya Default Template Nota Pembelian"
                            :options="[
                                'sederhana' => 'Nota Sederhana (Ringkas)',
                                'kop_toko' => 'Nota dengan Kop Toko',
                                'identitas_penyedia' => 'Nota dengan Identitas Penyedia Lengkap',
                            ]"
                        />

                        <div>
                            <label for="letterhead-text" class="mb-1.5 block text-xs font-medium text-slate-700">Teks Kop Kustom (Opsional)</label>
                            <textarea
                                id="letterhead-text"
                                wire:model="letterhead_text"
                                rows="2"
                                placeholder="Kosongkan untuk memakai NPSN, Alamat &amp; Telepon otomatis dari profil lembaga"
                                class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 focus:outline-none"
                            ></textarea>
                        </div>

                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
                                <input type="checkbox" wire:model.live="show_nip" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                                <span>Tampilkan NIP Penanda Tangan</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
                                <input type="checkbox" wire:model.live="show_signatures" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                                <span>Tampilkan Area Tanda Tangan</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
                                <input type="checkbox" wire:model.live="show_stamp" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                                <span>Tampilkan Stempel Sekolah pada BKP/Honor</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
                                <input type="checkbox" wire:model.live="show_store_stamp" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                                <span>Tampilkan Stempel Toko di Nota</span>
                            </label>
                        </div>
                    </div>
                </div>
            @endif

            @if ($activeTab === 'preview')
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900">Pratinjau Dokumen PDF (Live)</h3>
                            <p class="text-xs text-slate-500">
                                Pratinjau menggunakan pengaturan di atas ({{ $paper_size }}, {{ $paper_orientation }}, font {{ $font_family }} {{ $font_size }}pt, nota {{ $nota_style }}).
                            </p>
                        </div>
                    </div>

                    @if ($previewHtml)
                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-100">
                            <iframe
                                title="Pratinjau Dokumen PDF"
                                srcdoc="{{ $previewHtml }}"
                                class="h-[680px] w-full border-0"
                            ></iframe>
                        </div>
                    @endif
                </div>
            @endif

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                <x-ui.button type="submit" variant="primary" icon="save">
                    Simpan Pengaturan Dokumen
                </x-ui.button>
            </div>
        </form>
    @endif
</div>
