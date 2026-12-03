<div class="space-y-6">
    @if ($activeInstitutionId === null)
        <x-ui.card>
            <x-ui.empty-state
                icon="building-2"
                title="Belum ada lembaga aktif"
                description="Pilih atau tambahkan lembaga terlebih dahulu untuk mengelola template dan melihat riwayat dokumen."
            >
                <x-slot:action>
                    <x-ui.button href="{{ route('lembaga.index') }}" variant="primary" icon="building-2">
                        Kelola Lembaga
                    </x-ui.button>
                </x-slot:action>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        {{-- Ringkasan Statistik Read-Only (FR-9) --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.stat-card label="Total Dokumen Digenerate" :value="(string) $stats['total']" icon="file-check-2" />
            <x-ui.stat-card label="Paket BKP + Nota" :value="(string) $stats['nota']" icon="receipt" />
            <x-ui.stat-card label="Paket BKP + Honor" :value="(string) $stats['honor']" icon="users" />
            <x-ui.stat-card label="Transaksi Belum Digenerate" :value="(string) $stats['pending_tx']" icon="clock" />
        </div>

        {{-- 3.1 Daftar Template Dokumen (FR-10 & FR-13) --}}
        <x-ui.card
            title="Daftar Template Dokumen"
            subtitle="Kelola layout bawaan, duplikat varian Nota untuk penyedia tertentu, atau buat template lampiran kustom (mis. BAST)."
            :padding="false"
        >
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button href="{{ route('pengaturan.index') }}" variant="secondary" size="sm" icon="settings">
                        Atur Kop, Stempel &amp; Layout
                    </x-ui.button>
                    <x-ui.button variant="primary" size="sm" icon="plus" wire:click="openCreateCustomTemplate">
                        + Tambah Template Kustom
                    </x-ui.button>
                </div>
            </x-slot:actions>

            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.th>Nama Template</x-ui.table.th>
                    <x-ui.table.th>Tipe</x-ui.table.th>
                    <x-ui.table.th>Kategori</x-ui.table.th>
                    <x-ui.table.th>Detail / Penggunaan</x-ui.table.th>
                    <x-ui.table.th align="right">Aksi</x-ui.table.th>
                </x-slot:head>

                @foreach ($templates as $tpl)
                    <x-ui.table.row wire:key="tpl-{{ $tpl->id }}">
                        <x-ui.table.td class="font-semibold text-slate-900">
                            {{ $tpl->template_name }}
                        </x-ui.table.td>

                        <x-ui.table.td>
                            <x-ui.badge variant="{{ $tpl->isCustom() ? 'primary' : 'info' }}" dot>
                                {{ $tpl->typeLabel() }}
                            </x-ui.badge>
                        </x-ui.table.td>

                        <x-ui.table.td>
                            <x-ui.badge variant="{{ $tpl->isBuiltIn() ? 'neutral' : 'success' }}">
                                {{ $tpl->isBuiltIn() ? 'Bawaan' : 'Kustom' }}
                            </x-ui.badge>
                        </x-ui.table.td>

                        <x-ui.table.td class="text-xs text-slate-500">
                            @if ($tpl->isCustom())
                                {{ count($tpl->field_schema ?? []) }} field isian • {{ $tpl->document_attachments_count }} lampiran
                            @elseif ($tpl->document_type === 'nota')
                                Gaya: <span class="font-medium text-slate-700">{{ $tpl->configuration['nota_style'] ?? 'kop_toko' }}</span>
                                @if ($tpl->penyedia_count > 0)
                                    • Dipakai {{ $tpl->penyedia_count }} penyedia
                                @endif
                            @else
                                Template resmi standar lembaga
                            @endif
                        </x-ui.table.td>

                        <x-ui.table.td align="right" class="whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1">
                                <x-ui.button variant="ghost" size="xs" icon="pencil" wire:click="openEditTemplate({{ $tpl->id }})">
                                    {{ $tpl->isCustom() ? 'Edit Field & Layout' : 'Edit Layout' }}
                                </x-ui.button>

                                <x-ui.button variant="ghost" size="xs" icon="eye" wire:click="previewTemplate({{ $tpl->id }})">
                                    Preview
                                </x-ui.button>

                                @if ($tpl->document_type === 'nota')
                                    <x-ui.button
                                        variant="secondary"
                                        size="xs"
                                        icon="copy"
                                        wire:click="duplicateNotaTemplate({{ $tpl->id }})"
                                        title="Duplikat sebagai Template Baru"
                                    >
                                        Duplikat
                                    </x-ui.button>
                                @endif

                                @if (!$tpl->isBuiltIn())
                                    <x-ui.button
                                        variant="ghost"
                                        size="xs"
                                        icon="trash-2"
                                        class="text-rose-600 hover:bg-rose-50"
                                        wire:click="deleteTemplate({{ $tpl->id }})"
                                        wire:confirm="Hapus template ini?"
                                    >
                                        Hapus
                                    </x-ui.button>
                                @endif
                            </div>
                        </x-ui.table.td>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        </x-ui.card>

        {{-- 3.2 Riwayat Generate Dokumen (Read-only + Unduh Ulang) --}}
        <x-ui.card :padding="false">
            <x-slot:header>
                <div class="flex w-full flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Riwayat Dokumen yang Sudah Dibuat</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Log historis dokumen yang telah digenerate. Pembuatan dokumen baru dilakukan dari menu
                            <a href="{{ route('transaksi.index') }}" class="font-semibold text-indigo-600 hover:underline">Transaksi</a>.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.input
                            wire:model.live.debounce.300ms="search"
                            placeholder="Cari No. Bukti / Uraian..."
                            icon="search"
                        />
                        <x-ui.select
                            wire:model.live="filterType"
                            placeholder="Semua Jenis"
                            :options="[
                                'bkp_nota' => 'BKP + Nota',
                                'bkp_honor' => 'BKP + Honor',
                            ]"
                        />
                    </div>
                </div>
            </x-slot:header>

            @if ($generations->isEmpty())
                <div class="p-6">
                    <x-ui.empty-state
                        icon="file-text"
                        title="Belum ada riwayat dokumen"
                        description="Dokumen PDF yang dibuat melalui menu Transaksi akan tercatat secara otomatis di sini."
                    >
                        <x-slot:action>
                            <x-ui.button href="{{ route('transaksi.index') }}" variant="primary" icon="receipt-text">
                                Buka Menu Transaksi
                            </x-ui.button>
                        </x-slot:action>
                    </x-ui.empty-state>
                </div>
            @else
                <x-ui.table>
                    <x-slot:head>
                        <x-ui.table.th>Waktu Generate</x-ui.table.th>
                        <x-ui.table.th>No. Bukti</x-ui.table.th>
                        <x-ui.table.th>Jenis &amp; Gaya</x-ui.table.th>
                        <x-ui.table.th>Transaksi</x-ui.table.th>
                        <x-ui.table.th align="right">Unduh Ulang</x-ui.table.th>
                    </x-slot:head>

                    @foreach ($generations as $gen)
                        @php
                            $tx = $gen->transaction;
                        @endphp
                        <x-ui.table.row wire:key="gen-{{ $gen->id }}">
                            <x-ui.table.td class="whitespace-nowrap text-xs text-slate-500">
                                <span class="block font-medium text-slate-800">{{ \App\Support\Format::tanggal($gen->generated_at) }}</span>
                                <span>{{ $gen->generated_at?->timezone('Asia/Jakarta')->format('H:i') }} WIB</span>
                            </x-ui.table.td>

                            <x-ui.table.td class="whitespace-nowrap">
                                <span class="font-semibold text-slate-900">{{ $tx?->receipt_number ?: '-' }}</span>
                                <span class="block text-[11px] text-slate-400">No. Doc: {{ $gen->doc_number ?: ($tx?->no_nota ?: '-') }}</span>
                            </x-ui.table.td>

                            <x-ui.table.td>
                                <x-ui.badge variant="{{ $gen->document_type === 'bkp_honor' ? 'primary' : 'info' }}" dot>
                                    {{ $gen->document_type === 'bkp_honor' ? 'BKP + Honor' : 'BKP + Nota' }}
                                </x-ui.badge>
                                <p class="mt-1 text-[11px] text-slate-500">
                                    Varian: {{ strtoupper($gen->package_variant ?? 'paket') }}
                                    @if (!empty($gen->metadata['page_count']))
                                        • {{ $gen->metadata['page_count'] }} hal.
                                    @endif
                                </p>
                            </x-ui.table.td>

                            <x-ui.table.td>
                                <p class="max-w-xs truncate font-medium text-slate-800">{{ $tx?->description ?? '-' }}</p>
                                <p class="text-[11px] text-slate-500">
                                    {{ $tx?->penyedia?->nama ?? '-' }} • {{ \App\Support\Format::rupiah($tx?->amount ?? 0) }}
                                </p>
                            </x-ui.table.td>

                            <x-ui.table.td align="right" class="whitespace-nowrap">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1">
                                    <x-ui.button
                                        variant="success"
                                        size="xs"
                                        icon="download"
                                        href="{{ route('transaksi.documents.download', [$tx, $gen, 'variant' => 'paket']) }}"
                                    >
                                        Paket PDF
                                    </x-ui.button>
                                    <x-ui.button
                                        variant="secondary"
                                        size="xs"
                                        href="{{ route('transaksi.documents.download', [$tx, $gen, 'variant' => 'bkp']) }}"
                                    >
                                        BKP
                                    </x-ui.button>
                                    <x-ui.button
                                        variant="secondary"
                                        size="xs"
                                        href="{{ route('transaksi.documents.download', [$tx, $gen, 'variant' => 'nota']) }}"
                                    >
                                        {{ $gen->document_type === 'bkp_honor' ? 'Honor' : 'Nota' }}
                                    </x-ui.button>
                                    <x-ui.button
                                        variant="secondary"
                                        size="xs"
                                        icon="archive"
                                        href="{{ route('transaksi.documents.download', [$tx, $gen, 'variant' => 'zip']) }}"
                                    >
                                        ZIP
                                    </x-ui.button>
                                </div>
                            </x-ui.table.td>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>

                @if ($generations->hasPages())
                    <div class="border-t border-slate-100 px-5 py-3">
                        {{ $generations->links('vendor.livewire.tailwind-no-scroll') }}
                    </div>
                @endif
            @endif
        </x-ui.card>
    @endif

    {{-- Modal Tambah / Edit Template --}}
    <x-ui.modal
        wire:model="showTemplateModal"
        :title="$editingTemplateId ? 'Edit Template: '.$tpl_name : 'Tambah Template Kustom Baru'"
        maxWidth="2xl"
    >
        <form wire:submit="saveTemplate" class="space-y-4">
            <x-ui.input
                wire:model="tpl_name"
                name="tpl_name"
                label="Nama Template"
                placeholder="Contoh: Berita Acara Serah Terima (BAST)"
                required
            />

            @if ($tpl_type === 'nota')
                <div class="space-y-3 rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                    <x-ui.select
                        wire:model="cfg_nota_style"
                        name="cfg_nota_style"
                        label="Gaya Layout Nota"
                        :options="[
                            'sederhana' => 'Nota Sederhana (Ringkas)',
                            'kop_toko' => 'Nota dengan Kop Toko',
                            'identitas_penyedia' => 'Nota dengan Identitas Penyedia Lengkap',
                        ]"
                    />
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
                        <input type="checkbox" wire:model="cfg_show_store_stamp" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                        <span>Tampilkan Stempel Toko bila tersedia</span>
                    </label>
                </div>
            @elseif ($tpl_type === 'custom')
                <div class="space-y-3 rounded-lg border border-slate-200 bg-slate-50/70 p-4">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <x-ui.input wire:model="cfg_header_title" name="cfg_header_title" label="Judul Tercetak di Dokumen" placeholder="Kosong = sama dengan Nama Template" />
                        <x-ui.select
                            wire:model="cfg_signature_mode"
                            name="cfg_signature_mode"
                            label="Penanda Tangan Dokumen"
                            :options="[
                                'institution_and_penyedia' => 'Kepala Sekolah &amp; Penyedia / Toko',
                                'institution' => 'Kepala Sekolah &amp; Bendahara Lembaga',
                            ]"
                        />
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700">Paragraf Pembuka</label>
                        <textarea wire:model="cfg_intro_text" rows="2" class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none"></textarea>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700">Paragraf Penutup</label>
                        <textarea wire:model="cfg_closing_text" rows="2" class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none"></textarea>
                    </div>

                    <div class="flex flex-wrap gap-4 pt-1">
                        <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_letterhead" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan Kop Sekolah</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_signatures" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan Area Tanda Tangan</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_stamp" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan Stempel Sekolah</span>
                        </label>
                    </div>
                </div>

                {{-- Skema Field Dinamis --}}
                <div class="space-y-2.5">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-semibold text-slate-800">Daftar Field Isian Dinamis</p>
                        <x-ui.button type="button" variant="secondary" size="xs" icon="plus" wire:click="addSchemaField">
                            Tambah Field
                        </x-ui.button>
                    </div>

                    @error('fieldSchema')
                        <p class="text-xs text-rose-600">{{ $message }}</p>
                    @enderror

                    <div class="space-y-2 max-h-60 overflow-y-auto pr-1">
                        @foreach ($fieldSchema as $idx => $field)
                            <div wire:key="schema-field-{{ $idx }}" class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white p-2.5">
                                <div class="flex-1 min-w-[180px]">
                                    <input
                                        type="text"
                                        wire:model="fieldSchema.{{ $idx }}.label"
                                        placeholder="Label field (mis. Nomor BAST)"
                                        class="h-8 w-full rounded-md border border-slate-200 px-2.5 text-xs text-slate-900 focus:border-indigo-500 focus:outline-none"
                                    >
                                </div>
                                <div class="w-32">
                                    <select
                                        wire:model="fieldSchema.{{ $idx }}.type"
                                        class="h-8 w-full rounded-md border border-slate-200 bg-white px-2 text-xs text-slate-800 focus:border-indigo-500 focus:outline-none"
                                    >
                                        <option value="text">Teks</option>
                                        <option value="number">Angka</option>
                                        <option value="date">Tanggal</option>
                                        <option value="textarea">Teks Panjang</option>
                                    </select>
                                </div>
                                <label class="inline-flex items-center gap-1.5 text-xs text-slate-700">
                                    <input type="checkbox" wire:model="fieldSchema.{{ $idx }}.required" class="h-3.5 w-3.5 rounded border-slate-300 text-indigo-600">
                                    <span>Wajib</span>
                                </label>
                                <x-ui.button
                                    type="button"
                                    variant="ghost"
                                    size="xs"
                                    icon="trash-2"
                                    class="text-rose-600"
                                    wire:click="removeSchemaField({{ $idx }})"
                                />
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-slate-50/70 p-4 sm:grid-cols-2">
                    <x-ui.select
                        wire:model="cfg_kop_position"
                        name="cfg_kop_position"
                        label="Posisi Kop"
                        :options="['center' => 'Rata Tengah', 'left' => 'Rata Kiri', 'banner' => 'Banner Penuh']"
                    />
                    <x-ui.select
                        wire:model="cfg_signature_position"
                        name="cfg_signature_position"
                        label="Posisi Tanda Tangan"
                        :options="['split' => 'Kepsek Kiri — Bendahara Kanan', 'swapped' => 'Bendahara Kiri — Kepsek Kanan', 'right_only' => 'Bendahara Kanan']"
                    />
                    <x-ui.select
                        wire:model="cfg_stamp_position"
                        name="cfg_stamp_position"
                        label="Posisi Stempel"
                        :options="['left' => 'Kiri', 'center' => 'Tengah', 'right' => 'Kanan']"
                    />
                    <div class="flex flex-col justify-center gap-1.5 pt-2">
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_letterhead" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan Kop</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_signatures" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan TTD</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_stamp" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan Stempel</span>
                        </label>
                    </div>
                </div>
            @endif

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                <x-ui.button variant="secondary" x-on:click="open = false">Batal</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="save">Simpan Template</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    {{-- Modal Preview Template --}}
    <x-ui.modal
        wire:model="showTemplatePreviewModal"
        :title="'Preview Template: '.$previewTemplateName"
        maxWidth="3xl"
    >
        @if ($previewTemplateHtml)
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-100">
                <iframe title="Pratinjau Template Dokumen" srcdoc="{{ $previewTemplateHtml }}" class="h-[520px] w-full border-0"></iframe>
            </div>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">Tutup</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
