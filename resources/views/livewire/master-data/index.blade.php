<div class="space-y-6">
    @if ($activeInstitutionId === null)
        <x-ui.card>
            <x-ui.empty-state
                icon="building-2"
                title="Belum ada lembaga aktif"
                description="Tambahkan atau pilih lembaga terlebih dahulu untuk mengelola Master Penyedia."
            >
                <x-slot:action>
                    <x-ui.button href="{{ route('lembaga.index') }}" variant="primary" icon="building-2">
                        Kelola Lembaga
                    </x-ui.button>
                </x-slot:action>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        {{-- Filter Tipe & Tambah Penyedia --}}
        <div class="flex flex-col gap-3 rounded-xl border border-slate-200/80 bg-white px-4 py-3 shadow-xs sm:flex-row sm:items-center sm:justify-between">
            <div class="inline-flex rounded-lg bg-slate-100 p-1">
                <button
                    type="button"
                    wire:click="setFilterTipe('')"
                    @class([
                        'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition-colors',
                        'bg-white text-slate-900 shadow-xs' => $filterTipe === '',
                        'text-slate-600 hover:text-slate-900' => $filterTipe !== '',
                    ])
                >
                    <span>Semua</span>
                </button>

                <button
                    type="button"
                    wire:click="setFilterTipe('toko')"
                    @class([
                        'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition-colors',
                        'bg-white text-slate-900 shadow-xs' => $filterTipe === 'toko',
                        'text-slate-600 hover:text-slate-900' => $filterTipe !== 'toko',
                    ])
                >
                    <x-ui.icon name="store" class="h-3.5 w-3.5" />
                    <span>Toko</span>
                </button>

                <button
                    type="button"
                    wire:click="setFilterTipe('perorangan')"
                    @class([
                        'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition-colors',
                        'bg-white text-slate-900 shadow-xs' => $filterTipe === 'perorangan',
                        'text-slate-600 hover:text-slate-900' => $filterTipe !== 'perorangan',
                    ])
                >
                    <x-ui.icon name="user" class="h-3.5 w-3.5" />
                    <span>Perorangan (Honor)</span>
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button variant="secondary" size="sm" icon="user-plus" wire:click="openCreateModal('perorangan')">
                    Tambah Perorangan
                </x-ui.button>
                <x-ui.button variant="primary" size="sm" icon="plus" wire:click="openCreateModal('toko')">
                    Tambah Toko
                </x-ui.button>
            </div>
        </div>

        {{-- List Card --}}
        <x-ui.card :padding="false">
            <x-slot:header>
                <div class="flex w-full flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Daftar Master Penyedia</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Tipe <strong>Toko</strong> menghasilkan BKP + Nota; tipe <strong>Perorangan</strong> menghasilkan BKP + Tanda Terima Honor.
                        </p>
                    </div>

                    <div class="w-full sm:w-64">
                        <x-ui.input
                            wire:model.live.debounce.300ms="search"
                            placeholder="Cari nama, jabatan, NIP..."
                            icon="search"
                        />
                    </div>
                </div>
            </x-slot:header>

            @if ($records->isEmpty())
                <div class="p-6">
                    <x-ui.empty-state
                        icon="users"
                        title="{{ $search !== '' ? 'Data tidak ditemukan' : 'Belum ada master penyedia' }}"
                        description="Data penyedia terisi otomatis saat impor ARKAS atau dapat ditambahkan secara manual."
                    />
                </div>
            @else
                <x-ui.table class="rounded-none border-0">
                    <x-slot:head>
                        <x-ui.table.th>Penyedia</x-ui.table.th>
                        <x-ui.table.th>Tipe</x-ui.table.th>
                        <x-ui.table.th>Jenis Usaha / Jabatan</x-ui.table.th>
                        <x-ui.table.th>Identitas &amp; Kontak</x-ui.table.th>
                        <x-ui.table.th>Transaksi</x-ui.table.th>
                        <x-ui.table.th align="right">Aksi</x-ui.table.th>
                    </x-slot:head>

                    @foreach ($records as $record)
                        <x-ui.table.row wire:key="penyedia-{{ $record->id }}">
                            <x-ui.table.td>
                                <p class="font-medium text-slate-900">{{ $record->nama }}</p>
                                @if ($record->isToko())
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $record->owner ? 'Pemilik: '.$record->owner : ($record->address ?: 'Alamat belum diisi') }}
                                    </p>
                                @else
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $record->nip_nuptk ? 'NIP/NUPTK: '.$record->nip_nuptk : 'Tanpa NIP/NUPTK' }}
                                    </p>
                                @endif
                            </x-ui.table.td>

                            <x-ui.table.td>
                                @if ($record->isPerorangan())
                                    <x-ui.badge variant="primary" dot>Perorangan</x-ui.badge>
                                @else
                                    <x-ui.badge variant="info" dot>Toko</x-ui.badge>
                                @endif
                            </x-ui.table.td>

                            <x-ui.table.td class="text-xs text-slate-700">
                                {{ $record->deskripsi ?: ($record->isPerorangan() ? 'Guru / Staf' : 'Umum') }}
                            </x-ui.table.td>

                            <x-ui.table.td class="text-xs">
                                <p class="text-slate-700">HP: {{ $record->hp ?: '-' }}</p>
                                @if ($record->isToko())
                                    <p class="text-slate-500">NPWP: {{ $record->npwp ?: '-' }}</p>
                                    @if ($record->notaTemplate)
                                        <p class="text-[11px] font-medium text-indigo-600">Template: {{ $record->notaTemplate->template_name }}</p>
                                    @endif
                                @elseif ($record->rekening_bank)
                                    <p class="text-slate-500">Rek: {{ $record->rekening_bank }}</p>
                                @endif
                            </x-ui.table.td>

                            <x-ui.table.td>
                                <button
                                    type="button"
                                    wire:click="showRelatedTransactions({{ $record->id }})"
                                    class="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-600 hover:text-indigo-800"
                                >
                                    <span>{{ $record->transactions_count }} transaksi</span>
                                    <x-ui.icon name="external-link" class="h-3 w-3" />
                                </button>
                            </x-ui.table.td>

                            <x-ui.table.td align="right" class="whitespace-nowrap">
                                <x-ui.button
                                    variant="ghost"
                                    size="xs"
                                    icon="repeat"
                                    wire:click="toggleTipe({{ $record->id }})"
                                    title="Ubah tipe Toko/Perorangan"
                                >
                                    {{ $record->isPerorangan() ? 'Jadikan Toko' : 'Jadikan Perorangan' }}
                                </x-ui.button>
                                <x-ui.button variant="ghost" size="xs" icon="pencil" wire:click="openEditModal({{ $record->id }})">
                                    Edit
                                </x-ui.button>
                                <x-ui.button
                                    variant="ghost"
                                    size="xs"
                                    icon="trash-2"
                                    class="text-rose-600 hover:bg-rose-50"
                                    wire:click="confirmDelete({{ $record->id }})"
                                >
                                    Hapus
                                </x-ui.button>
                            </x-ui.table.td>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>

                @if ($records->hasPages())
                    <div class="border-t border-slate-100 px-5 py-3">
                        {{ $records->links('vendor.livewire.tailwind-no-scroll') }}
                    </div>
                @endif
            @endif
        </x-ui.card>
    @endif

    {{-- Modal Tambah / Edit Penyedia --}}
    <x-ui.modal
        wire:model="showFormModal"
        :title="$editingId ? 'Edit Master Penyedia' : 'Tambah Master Penyedia'"
        maxWidth="lg"
    >
        <form wire:submit="save" class="space-y-4">
            <x-ui.select
                wire:model.live="tipe"
                name="tipe"
                label="Tipe Penyedia"
                :options="['toko' => 'Toko / Badan Usaha (BKP + Nota)', 'perorangan' => 'Perorangan (BKP + Tanda Terima Honor)']"
                required
            />

            <x-ui.input
                wire:model="nama"
                name="nama"
                :label="$tipe === 'perorangan' ? 'Nama Penerima Honor' : 'Nama Toko / Penyedia'"
                required
            />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-ui.input
                    wire:model="deskripsi"
                    name="deskripsi"
                    :label="$tipe === 'perorangan' ? 'Jabatan (Guru / Staf / Lainnya)' : 'Jenis Usaha / Barang'"
                />
                <x-ui.input wire:model="hp" name="hp" label="No. HP / Telepon" />
            </div>

            @if ($tipe === 'toko')
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.input wire:model="owner" name="owner" label="Nama Pemilik (Owner)" />
                    <x-ui.input wire:model="npwp" name="npwp" label="NPWP Toko" />
                </div>

                <div>
                    <label for="penyedia-address" class="mb-1.5 block text-xs font-medium text-slate-700">Alamat Toko</label>
                    <textarea
                        id="penyedia-address"
                        wire:model="address"
                        rows="2"
                        class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 focus:outline-none"
                    ></textarea>
                </div>

                <x-ui.select
                    wire:model="nota_template_id"
                    name="nota_template_id"
                    label="Template Nota (FR-13)"
                    placeholder="Default Lembaga (Standar)"
                    :options="$notaTemplates"
                    hint="Kosongkan untuk menggunakan template Nota default lembaga."
                />

                <div>
                    <label for="penyedia-kop" class="mb-1.5 block text-xs font-medium text-slate-700">Kop Nota Toko (Opsional)</label>
                    <textarea
                        id="penyedia-kop"
                        wire:model="kop"
                        rows="2"
                        placeholder="Teks header/kop yang tercetak di Nota Pembelian"
                        class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 focus:outline-none"
                    ></textarea>
                </div>

                <div class="rounded-lg border border-slate-200/80 bg-slate-50/70 p-3 space-y-2">
                    <label for="penyedia-stempel-upload" class="block text-xs font-medium text-slate-700">
                        Stempel Toko PNG Transparan (Opsional)
                    </label>
                    <input
                        id="penyedia-stempel-upload"
                        type="file"
                        wire:model="stempel_upload"
                        accept="image/png,image/jpeg,image/webp"
                        class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100"
                    >
                    @error('stempel_upload')
                        <p class="text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                    @if ($editingId && $existing_stempel_path && !$remove_stempel)
                        <div class="flex items-center justify-between gap-2 pt-1">
                            <img src="{{ route('master-data.penyedia.stamp', $editingId) }}?v={{ md5($existing_stempel_path) }}" alt="Stempel Toko" class="h-12 w-auto rounded border border-slate-200 bg-white p-1">
                            <x-ui.button type="button" variant="ghost" size="xs" icon="trash-2" class="text-rose-600" wire:click="markRemoveStamp">
                                Hapus Stempel
                            </x-ui.button>
                        </div>
                    @endif
                </div>
            @else
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.input wire:model="nip_nuptk" name="nip_nuptk" label="NIP / NUPTK (Opsional)" />
                    <x-ui.input wire:model="rekening_bank" name="rekening_bank" label="Rekening Bank (Opsional)" />
                </div>
            @endif

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                <x-ui.button variant="secondary" x-on:click="open = false">Batal</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="save">Simpan</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    {{-- Modal Konfirmasi Hapus dengan Validasi Relasi --}}
    <x-ui.modal wire:model="showDeleteModal" title="Hapus Master Penyedia" maxWidth="md">
        @if ($deletingTxCount > 0)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-800">
                <p class="font-semibold">Penghapusan Diblokir (Masih Memiliki Relasi)</p>
                <p class="mt-1">
                    <span class="font-semibold">{{ $deletingName }}</span> masih digunakan pada
                    <span class="font-semibold">{{ $deletingTxCount }}</span> transaksi sehingga tidak dapat dihapus.
                </p>
            </div>
        @else
            <p class="text-sm text-slate-600">
                Yakin ingin menghapus <span class="font-semibold text-slate-900">{{ $deletingName }}</span>?
            </p>
        @endif

        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">Tutup</x-ui.button>
            @if ($deletingTxCount === 0)
                <x-ui.button variant="danger" icon="trash-2" wire:click="delete">Hapus</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>

    {{-- Modal Daftar Transaksi Terkait --}}
    <x-ui.modal
        wire:model="showTransactionsModal"
        title="Daftar Transaksi Terkait"
        :subtitle="$relatedEntityName"
        maxWidth="2xl"
    >
        @if ($relatedTransactions->isEmpty())
            <x-ui.empty-state compact icon="receipt-text" title="Belum ada transaksi terkait" />
        @else
            <x-ui.table>
                <x-slot:head>
                    <x-ui.table.th>No. Bukti</x-ui.table.th>
                    <x-ui.table.th>Tanggal</x-ui.table.th>
                    <x-ui.table.th>Uraian</x-ui.table.th>
                    <x-ui.table.th align="right">Nilai</x-ui.table.th>
                    <x-ui.table.th align="right">Aksi</x-ui.table.th>
                </x-slot:head>

                @foreach ($relatedTransactions as $tx)
                    <x-ui.table.row>
                        <x-ui.table.td class="whitespace-nowrap font-medium">{{ $tx->receipt_number ?: '-' }}</x-ui.table.td>
                        <x-ui.table.td class="whitespace-nowrap text-xs">{{ \App\Support\Format::tanggal($tx->transaction_date) }}</x-ui.table.td>
                        <x-ui.table.td><p class="max-w-xs truncate text-xs">{{ $tx->description }}</p></x-ui.table.td>
                        <x-ui.table.td align="right" numeric class="text-xs font-medium">{{ \App\Support\Format::rupiah($tx->amount) }}</x-ui.table.td>
                        <x-ui.table.td align="right">
                            <x-ui.button href="{{ route('transaksi.show', $tx) }}" variant="ghost" size="xs" icon="eye">
                                Detail
                            </x-ui.button>
                        </x-ui.table.td>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.modal>
</div>
