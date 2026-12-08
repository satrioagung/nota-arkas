<div class="space-y-6">
    @if ($activeInstitutionId === null)
        <x-ui.card>
            <x-ui.empty-state
                icon="building-2"
                title="Belum ada lembaga aktif"
                description="Pilih atau tambahkan lembaga terlebih dahulu untuk mengelola template dokumen."
            >
                <x-slot:action>
                    <x-ui.button href="{{ route('lembaga.index') }}" variant="primary" icon="building-2">
                        Kelola Lembaga
                    </x-ui.button>
                </x-slot:action>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        {{-- Ringkasan Statistik Read-Only --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.stat-card label="Total Dokumen Digenerate" :value="(string) $stats['total']" icon="file-check-2" />
            <x-ui.stat-card label="Paket BKP + Nota" :value="(string) $stats['nota']" icon="receipt" />
            <x-ui.stat-card label="Paket BKP + Honor" :value="(string) $stats['honor']" icon="users" />
            <x-ui.stat-card label="Transaksi Belum Digenerate" :value="(string) $stats['pending_tx']" icon="clock" />
        </div>

        {{-- Bagian 1: Daftar Template Dokumen Utama --}}
        <x-ui.card
            title="Daftar Template Dokumen Utama"
            subtitle="Template standar (BKP Belanja, BKP Honor, Nota Default, Honor, BAST, Surat Pesanan, Surat Penawaran) dan template kustom/Word."
            :padding="false"
        >
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button href="{{ route('pengaturan.index') }}" variant="secondary" size="sm" icon="settings">
                        Atur Kop, Stempel &amp; Layout
                    </x-ui.button>

                    <x-ui.dropdown align="right" width="w-60">
                        <x-slot:trigger>
                            <x-ui.button variant="secondary" size="sm" icon="download" iconRight="chevron-down">
                                Contoh .docx
                            </x-ui.button>
                        </x-slot:trigger>

                        <x-ui.dropdown-item href="{{ route('dokumen.starter-docx', 'bkp') }}" icon="file-text">
                            Download Template BKP Belanja (.docx)
                        </x-ui.dropdown-item>
                        <x-ui.dropdown-item href="{{ route('dokumen.starter-docx', 'bkp_honor') }}" icon="file-text">
                            Download Template BKP Honor (.docx)
                        </x-ui.dropdown-item>
                        <x-ui.dropdown-item href="{{ route('dokumen.starter-docx', 'nota') }}" icon="receipt">
                            Download Template Nota (.docx)
                        </x-ui.dropdown-item>
                        <x-ui.dropdown-item href="{{ route('dokumen.starter-docx', 'honor') }}" icon="users">
                            Download Template Tanda Terima Honor (.docx)
                        </x-ui.dropdown-item>
                        <x-ui.dropdown-item href="{{ route('dokumen.starter-docx', 'bast') }}" icon="file-check">
                            Download Template BAST (.docx)
                        </x-ui.dropdown-item>
                        <x-ui.dropdown-item href="{{ route('dokumen.starter-docx', 'surat_pesanan') }}" icon="shopping-bag">
                            Download Template Surat Pesanan (.docx)
                        </x-ui.dropdown-item>
                        <x-ui.dropdown-item href="{{ route('dokumen.starter-docx', 'surat_penawaran') }}" icon="file-spreadsheet">
                            Download Template Surat Penawaran (.docx)
                        </x-ui.dropdown-item>
                        <x-ui.dropdown-item href="{{ route('dokumen.starter-docx', 'custom') }}" icon="file-plus">
                            Download Template Kustom (.docx)
                        </x-ui.dropdown-item>
                        <x-ui.dropdown-item wire:click="$set('showVariablesModal', true)" icon="book-open">
                            Lihat Kamus Variabel
                        </x-ui.dropdown-item>
                    </x-ui.dropdown>

                    <x-ui.button variant="secondary" size="sm" icon="upload" wire:click="openDocxImportModal('bkp')">
                        Import Word (.docx)
                    </x-ui.button>

                    <x-ui.button variant="primary" size="sm" icon="plus" wire:click="openCreateCustomTemplate">
                        Tambah Template Kustom
                    </x-ui.button>
                </div>
            </x-slot:actions>

            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.th>Nama Template</x-ui.table.th>
                    <x-ui.table.th>Tipe</x-ui.table.th>
                    <x-ui.table.th>Format</x-ui.table.th>
                    <x-ui.table.th>Kategori</x-ui.table.th>
                    <x-ui.table.th>Detail</x-ui.table.th>
                    <x-ui.table.th align="right">Aksi</x-ui.table.th>
                </x-slot:head>

                @foreach ($mainTemplates as $tpl)
                    <x-ui.table.row wire:key="main-tpl-{{ $tpl->id }}">
                        <x-ui.table.td class="font-semibold text-slate-900">
                            {{ $tpl->template_name }}
                        </x-ui.table.td>

                        <x-ui.table.td>
                            <x-ui.badge variant="{{ $tpl->isCustom() ? 'primary' : 'info' }}" dot>
                                {{ $tpl->typeLabel() }}
                            </x-ui.badge>
                        </x-ui.table.td>

                        <x-ui.table.td>
                            @if ($tpl->isDocx())
                                <x-ui.badge variant="warning">Word (.docx)</x-ui.badge>
                            @else
                                <x-ui.badge variant="neutral">PDF / HTML</x-ui.badge>
                            @endif
                        </x-ui.table.td>

                        <x-ui.table.td>
                            <x-ui.badge variant="{{ $tpl->isBuiltIn() ? 'neutral' : 'success' }}">
                                {{ $tpl->isBuiltIn() ? ($tpl->is_default ? 'Default / Bawaan' : 'Bawaan') : 'Kustom' }}
                            </x-ui.badge>
                        </x-ui.table.td>

                        <x-ui.table.td class="text-xs text-slate-500">
                            @if ($tpl->isDocx())
                                {{ count($tpl->scanned_variables['all_variables'] ?? []) }} variabel Word terdeteksi
                            @elseif ($tpl->isCustom())
                                {{ count($tpl->field_schema ?? []) }} field isian • {{ $tpl->document_attachments_count }} lampiran
                            @elseif ($tpl->document_type === 'nota')
                                Gaya Default: <span class="font-medium text-slate-700">{{ $tpl->configuration['nota_style'] ?? 'kop_toko' }}</span>
                            @else
                                Template resmi standar lembaga
                            @endif
                        </x-ui.table.td>

                        <x-ui.table.td align="right" class="whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1">
                                <x-ui.button
                                    variant="ghost"
                                    size="xs"
                                    icon="download"
                                    href="{{ route('dokumen.templates.download-docx', $tpl) }}"
                                    title="Ekspor format .docx untuk diedit di Microsoft Word"
                                >
                                    Ekspor .docx
                                </x-ui.button>

                                <x-ui.button
                                    variant="ghost"
                                    size="xs"
                                    icon="upload"
                                    wire:click="openReplaceDocxModal({{ $tpl->id }})"
                                    title="Impor file .docx hasil edit Word untuk template ini"
                                >
                                    Impor .docx
                                </x-ui.button>

                                @if (!$tpl->isDocx())
                                    <x-ui.button variant="ghost" size="xs" icon="pencil" wire:click="openEditTemplate({{ $tpl->id }})">
                                        {{ $tpl->isCustom() ? 'Edit Field & Layout' : 'Edit Layout' }}
                                    </x-ui.button>
                                    <x-ui.button variant="ghost" size="xs" icon="eye" wire:click="previewTemplate({{ $tpl->id }})">
                                        Preview
                                    </x-ui.button>
                                @elseif ($tpl->isBuiltIn())
                                    <x-ui.button
                                        variant="ghost"
                                        size="xs"
                                        icon="rotate-ccw"
                                        wire:click="resetTemplateToHtml({{ $tpl->id }})"
                                        wire:confirm="Kembalikan template bawaan ini ke format HTML/PDF standar?"
                                    >
                                        Reset HTML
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

        {{-- Bagian 2: Pengelolaan Khusus Template Nota per Penyedia (Terpisah dari Template Dokumen Utama) --}}
        <x-ui.card
            title="Template Nota Khusus per Penyedia"
            subtitle="Varian nota khusus per toko dipisah di sini. Penyedia tanpa custom template otomatis menggunakan Template Nota Pembelian Default di atas."
            :padding="false"
        >
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($defaultNotaTemplate)
                        <x-ui.button
                            variant="secondary"
                            size="sm"
                            icon="copy"
                            wire:click="duplicateNotaTemplate({{ $defaultNotaTemplate->id }})"
                        >
                            Duplikat Nota Default
                        </x-ui.button>
                    @endif
                    <x-ui.button
                        variant="primary"
                        size="sm"
                        icon="upload"
                        wire:click="openDocxImportModal('nota')"
                    >
                        Import Nota Word (.docx)
                    </x-ui.button>
                </div>
            </x-slot:actions>

            {{-- Daftar Varian Template Nota Kustom --}}
            @if ($customNotaTemplates->isEmpty())
                <div class="border-b border-slate-100 p-5 text-xs text-slate-500">
                    Belum ada varian template Nota khusus penyedia. Klik <strong>Duplikat Nota Default</strong> atau <strong>Import Nota Word (.docx)</strong> jika suatu toko memerlukan layout nota tersendiri.
                </div>
            @else
                <div class="border-b border-slate-200/80">
                    <x-ui.table>
                        <x-slot:head>
                            <x-ui.table.th>Nama Varian Nota</x-ui.table.th>
                            <x-ui.table.th>Format</x-ui.table.th>
                            <x-ui.table.th>Pengaturan / Variabel</x-ui.table.th>
                            <x-ui.table.th>Dipakai Oleh</x-ui.table.th>
                            <x-ui.table.th align="right">Aksi</x-ui.table.th>
                        </x-slot:head>

                        @foreach ($customNotaTemplates as $notaTpl)
                            <x-ui.table.row wire:key="nota-tpl-{{ $notaTpl->id }}">
                                <x-ui.table.td class="font-semibold text-slate-900">{{ $notaTpl->template_name }}</x-ui.table.td>
                                <x-ui.table.td>
                                    <x-ui.badge variant="{{ $notaTpl->isDocx() ? 'warning' : 'neutral' }}">
                                        {{ $notaTpl->isDocx() ? 'Word (.docx)' : 'PDF / HTML' }}
                                    </x-ui.badge>
                                </x-ui.table.td>
                                <x-ui.table.td class="text-xs text-slate-500">
                                    @if ($notaTpl->isDocx())
                                        {{ count($notaTpl->scanned_variables['all_variables'] ?? []) }} variabel Word
                                    @else
                                        Gaya: <span class="font-medium text-slate-700">{{ $notaTpl->configuration['nota_style'] ?? 'kop_toko' }}</span>
                                    @endif
                                </x-ui.table.td>
                                <x-ui.table.td class="text-xs text-slate-600">
                                    {{ $notaTpl->penyedia_count }} toko
                                </x-ui.table.td>
                                <x-ui.table.td align="right" class="whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        @if ($notaTpl->isDocx())
                                            <x-ui.button variant="ghost" size="xs" icon="download" href="{{ route('dokumen.templates.download-docx', $notaTpl) }}">
                                                Unduh .docx
                                            </x-ui.button>
                                        @else
                                            <x-ui.button variant="ghost" size="xs" icon="pencil" wire:click="openEditTemplate({{ $notaTpl->id }})">
                                                Edit Layout
                                            </x-ui.button>
                                            <x-ui.button variant="ghost" size="xs" icon="eye" wire:click="previewTemplate({{ $notaTpl->id }})">
                                                Preview
                                            </x-ui.button>
                                        @endif
                                        <x-ui.button
                                            variant="ghost"
                                            size="xs"
                                            icon="trash-2"
                                            class="text-rose-600 hover:bg-rose-50"
                                            wire:click="deleteTemplate({{ $notaTpl->id }})"
                                            wire:confirm="Hapus varian template Nota ini?"
                                        >
                                            Hapus
                                        </x-ui.button>
                                    </div>
                                </x-ui.table.td>
                            </x-ui.table.row>
                        @endforeach
                    </x-ui.table>
                </div>
            @endif

            {{-- Pemetaan Template Nota per Toko --}}
            <div class="p-4 bg-slate-50/50">
                <p class="mb-3 text-xs font-semibold text-slate-800">Pemetaan Template Nota per Penyedia (Toko)</p>
                @if ($tokoList->isEmpty())
                    <p class="text-xs text-slate-500">Belum ada penyedia bertipe Toko untuk lembaga ini.</p>
                @else
                    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                        <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                            <thead class="bg-slate-50 text-[11px] font-semibold uppercase text-slate-500">
                                <tr>
                                    <th class="px-4 py-2.5">Nama Toko</th>
                                    <th class="px-4 py-2.5">No. HP / Pemilik</th>
                                    <th class="px-4 py-2.5 w-72">Template Nota Digunakan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($tokoList as $toko)
                                    <tr wire:key="toko-map-{{ $toko->id }}">
                                        <td class="px-4 py-2.5 font-medium text-slate-900">{{ $toko->nama }}</td>
                                        <td class="px-4 py-2.5 text-slate-500">
                                            {{ $toko->hp ?: '-' }}{{ $toko->owner ? ' • '.$toko->owner : '' }}
                                        </td>
                                        <td class="px-4 py-2.5">
                                            <select
                                                x-on:change="$wire.assignNotaTemplateToPenyedia({{ $toko->id }}, $event.target.value)"
                                                class="h-8 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-800 focus:border-indigo-500 focus:outline-none"
                                            >
                                                <option value="" @selected($toko->nota_template_id === null)>
                                                    Default Lembaga ({{ $defaultNotaTemplate?->template_name ?? 'Nota Pembelian Standar' }})
                                                </option>
                                                @foreach ($customNotaTemplates as $notaTpl)
                                                    <option value="{{ $notaTpl->id }}" @selected($toko->nota_template_id === $notaTpl->id)>
                                                        {{ $notaTpl->template_name }} ({{ $notaTpl->isDocx() ? '.docx' : 'HTML' }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </x-ui.card>
    @endif

    {{-- Modal Tambah / Edit Template HTML --}}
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
                            'kop_toko' => 'Nota Standar Resmi (Kotak Toko + Hijau 10 Baris)',
                            'sederhana' => 'Nota Sederhana (Ringkas)',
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
                        wire:model="cfg_stamp_position"
                        name="cfg_stamp_position"
                        label="Posisi Stempel Sekolah"
                        :options="['left' => 'Kepala Sekolah (Kiri)', 'center' => 'Bendahara (Tengah)', 'right' => 'Kanan']"
                    />
                    <div class="flex flex-col justify-center gap-1.5 pt-2">
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_letterhead" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan Kop Sekolah di Atas BKP</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_signatures" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan Area Tanda Tangan</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_stamp" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan Stempel Sekolah</span>
                        </label>
                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                            <input type="checkbox" wire:model="cfg_show_nip" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            <span>Tampilkan NIP</span>
                        </label>
                        @if (in_array($tpl_type, ['bast', 'surat_penawaran'], true))
                            <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                                <input type="checkbox" wire:model="cfg_show_store_stamp" class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                                <span>Tampilkan Stempel Penyedia / Toko</span>
                            </label>
                        @endif
                    </div>
                </div>
            @endif

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                <x-ui.button variant="secondary" x-on:click="open = false">Batal</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="save">Simpan Template</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    {{-- Modal Import / Replace Template Word (.docx) --}}
    <x-ui.modal
        wire:model="showDocxImportModal"
        :title="$editingDocxTemplateId ? 'Perbarui Template via Word (.docx)' : 'Import Template Microsoft Word (.docx)'"
        subtitle="Sistem otomatis memindai placeholder ${variabel} di dalam dokumen Word kamu."
        maxWidth="xl"
    >
        <form wire:submit="importDocxTemplate" class="space-y-4">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-ui.select
                    wire:model="docx_template_type"
                    name="docx_template_type"
                    label="Jenis Template"
                    :disabled="$editingDocxTemplateId !== null"
                    :options="[
                        'bkp' => 'BKP Belanja',
                        'bkp_honor' => 'BKP Honor',
                        'nota' => 'Nota (Khusus Penyedia)',
                        'honor' => 'Tanda Terima Honor',
                        'bast' => 'BAST',
                        'surat_pesanan' => 'Surat Pesanan',
                        'surat_penawaran' => 'Surat Penawaran',
                        'custom' => 'Lampiran Kustom Lainnya',
                    ]"
                    required
                />
                <x-ui.input
                    wire:model="docx_template_name"
                    name="docx_template_name"
                    label="Nama Template"
                    placeholder="Contoh: Nota Khusus Toko Mandiri"
                    required
                />
            </div>

            <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-4 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label for="docx-upload-input" class="text-xs font-semibold text-slate-800">
                        Pilih File .docx Hasil Edit Word
                    </label>
                    <button type="button" wire:click="$set('showVariablesModal', true)" class="text-[11px] font-medium text-indigo-600 hover:underline">
                        Lihat Kamus Variabel
                    </button>
                </div>

                <input
                    id="docx-upload-input"
                    type="file"
                    wire:model="docx_upload"
                    accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                    class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100"
                >
                @error('docx_upload')
                    <p class="text-xs text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            @if ($docx_scan_result)
                <div class="rounded-lg border border-emerald-200 bg-emerald-50/70 p-3.5 text-xs space-y-2">
                    <p class="font-semibold text-emerald-900">
                        {{ count($docx_scan_result['all_variables']) }} variabel ditemukan di dokumen Word:
                    </p>
                    @if ($docx_scan_result['system_variables'] !== [])
                        <p class="text-emerald-800">
                            <strong>Otomatis terisi sistem:</strong>
                            {{ collect($docx_scan_result['system_variables'])->map(fn ($v) => '${'.$v.'}')->implode(', ') }}
                        </p>
                    @endif
                    @if ($docx_scan_result['custom_variables'] !== [])
                        <p class="text-indigo-800">
                            <strong>Field isian tambahan (otomatis dibuat):</strong>
                            {{ collect($docx_scan_result['custom_variables'])->pluck('label')->implode(', ') }}
                        </p>
                    @endif
                </div>
            @endif

            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-[11px] text-amber-900">
                @if ($hasLibreOffice)
                    LibreOffice terdeteksi — template <code>.docx</code> dapat langsung dikonversi ke PDF otomatis saat generate!
                @else
                    Catatan: LibreOffice (<code>soffice</code>) belum terpasang di mesin ini, sehingga hasil template Word dapat langsung diunduh sebagai file <strong>.docx</strong> siap cetak, sedangkan PDF gabungan memakai renderer HTML/mPDF bawaan.
                @endif
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                <x-ui.button variant="secondary" x-on:click="open = false">Batal</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="upload">Simpan &amp; Jadikan Template</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    {{-- Modal Kamus Variabel .docx --}}
    <x-ui.modal wire:model="showVariablesModal" title="Kamus Variabel Template Word (.docx)" maxWidth="2xl">
        <div class="max-h-96 overflow-y-auto space-y-3 text-xs">
            <p class="text-slate-600">
                Gunakan format <code>${nama_variabel}</code> di dalam Microsoft Word. Variabel di luar daftar di bawah ini akan otomatis menjadi form isian kustom saat mengimpor template.
            </p>
            <table class="min-w-full divide-y divide-slate-200 border border-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="px-3 py-2 text-left">Variabel</th>
                        <th class="px-3 py-2 text-left">Grup</th>
                        <th class="px-3 py-2 text-left">Keterangan</th>
                        <th class="px-3 py-2 text-left">Contoh</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @foreach ($variableDictionary as $varKey => $meta)
                        <tr>
                            <td class="px-3 py-1.5 font-mono text-indigo-700">${{ '{'.$varKey.'}' }}</td>
                            <td class="px-3 py-1.5 text-slate-500">{{ $meta['group'] }}</td>
                            <td class="px-3 py-1.5 text-slate-800">{{ $meta['label'] }}</td>
                            <td class="px-3 py-1.5 text-slate-500">{{ $meta['example'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">Tutup</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Modal Preview Template HTML --}}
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
