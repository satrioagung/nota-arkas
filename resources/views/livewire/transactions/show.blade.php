<div class="space-y-6">
    {{-- Top Summary & Action Bar --}}
    <div class="flex flex-col gap-4 rounded-xl border border-slate-200/80 bg-white p-5 shadow-xs lg:flex-row lg:items-center lg:justify-between">
        <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.badge :variant="\App\Services\TransactionStatusService::statusVariant($evaluation['overall_status'])" dot>
                    {{ \App\Services\TransactionStatusService::statusLabel($evaluation['overall_status']) }}
                </x-ui.badge>

                <x-ui.badge variant="{{ $branchInfo['tipe'] === 'perorangan' ? 'primary' : 'info' }}">
                    {{ $branchInfo['label'] }}
                </x-ui.badge>

                @if ($transaction->butuh_review_penyedia)
                    <x-ui.badge variant="warning" dot>Perlu Review Penyedia</x-ui.badge>
                @endif

                @if ($effective['has_manual_override'])
                    <x-ui.badge variant="neutral">Memiliki Edit Manual</x-ui.badge>
                @endif

                @if ($transaction->sync_status === 'conflict')
                    <x-ui.badge variant="warning" dot>Konflik Sinkronisasi</x-ui.badge>
                @elseif ($transaction->sync_status === 'missing_in_source')
                    <x-ui.badge variant="danger" dot>Hilang dari ARKAS Terbaru</x-ui.badge>
                @endif
            </div>

            <p class="text-sm font-semibold text-slate-900">
                {{ $transaction->receipt_number ?: 'Tanpa No. Bukti' }} • {{ \App\Support\Format::tanggal($transaction->transaction_date) }}
                • <span class="tabular-nums text-indigo-700">{{ \App\Support\Format::rupiah($transaction->amount) }}</span>
            </p>

            @if (!$evaluation['bkp_complete'] || !$evaluation['nota_complete'])
                <p class="text-xs text-amber-700">
                    Kelengkapan kurang:
                    {{ collect([...$evaluation['missing_bkp'], ...$evaluation['missing_nota']])->implode(', ') }}
                </p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button href="{{ route('transaksi.index') }}" variant="secondary" size="sm" icon="arrow-left">
                Kembali ke Daftar
            </x-ui.button>

            @if ($transaction->documentGenerations->isNotEmpty())
                <x-ui.button variant="success" size="sm" icon="file-check-2" wire:click="openGenerateModal">
                    Detail Dokumen
                </x-ui.button>
            @else
                <x-ui.button variant="primary" size="sm" icon="file-text" wire:click="openGenerateModal">
                    Generate Dokumen
                </x-ui.button>
            @endif

            @if (!empty($transaction->source_snapshot))
                <x-ui.button
                    variant="secondary"
                    size="sm"
                    icon="rotate-ccw"
                    wire:click="resetToArkas"
                    wire:confirm="Kembalikan seluruh data transaksi, nota, dan rincian barang ke snapshot asli ARKAS?"
                >
                    Reset ke Data Asli ARKAS
                </x-ui.button>
            @elseif (($transaction->institution?->isManualMode() ?? false) && $transaction->source_transaction_id === null)
                <x-ui.button
                    variant="danger"
                    size="sm"
                    icon="trash-2"
                    wire:click="deleteManualTransaction"
                    wire:confirm="Hapus transaksi manual ini beserta baris Buku Kas terkait?"
                >
                    Hapus Transaksi
                </x-ui.button>
            @endif
        </div>
    </div>

    @if ($transaction->sync_status === 'conflict' && !empty($transaction->sync_conflict_data))
        @php
            $conflictDiffs = $transaction->sync_conflict_data['diffs'] ?? [];
        @endphp
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 space-y-3">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-semibold text-amber-950">Konflik Sinkronisasi Database ARKAS</p>
                    <p class="text-xs text-amber-800">
                        Data sumber ARKAS berubah setelah Anda melakukan edit manual. Edit manual Anda tetap aman hingga Anda memilih resolusi berikut.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button size="xs" variant="secondary" icon="shield-check" wire:click="resolveKeepManual">
                        Pertahankan Edit Manual
                    </x-ui.button>
                    <x-ui.button
                        size="xs"
                        variant="primary"
                        icon="refresh-cw"
                        wire:click="resolveUseArkas"
                        wire:confirm="Timpa edit manual transaksi ini dengan data terbaru dari ARKAS?"
                    >
                        Ambil Nilai Terbaru ARKAS
                    </x-ui.button>
                </div>
            </div>

            @if (!empty($conflictDiffs))
                <div class="overflow-x-auto rounded-lg border border-amber-200 bg-white">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 text-slate-500">
                            <tr>
                                <th class="px-3 py-2 text-left font-medium">Field</th>
                                <th class="px-3 py-2 text-left font-medium">Snapshot ARKAS Lama</th>
                                <th class="px-3 py-2 text-left font-medium">Nilai ARKAS Terbaru</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($conflictDiffs as $field => $diff)
                                <tr>
                                    <td class="px-3 py-2 font-medium text-slate-800">{{ $diff['label'] ?? $field }}</td>
                                    <td class="px-3 py-2 text-slate-600">
                                        {{ $field === 'amount' ? \App\Support\Format::rupiah($diff['old'] ?? 0) : ($diff['old'] ?: '-') }}
                                    </td>
                                    <td class="px-3 py-2 font-medium text-indigo-700">
                                        {{ $field === 'amount' ? \App\Support\Format::rupiah($diff['new'] ?? 0) : ($diff['new'] ?: '-') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    {{-- Tab Navigation --}}
    <div class="rounded-t-xl border border-b-0 border-slate-200/80 bg-white px-2 pt-2">
        <nav class="flex flex-wrap gap-1" aria-label="Tab detail transaksi">
            @php
                $tabs = [
                    'bkp' => ['label' => 'Informasi BKP', 'icon' => 'file-spreadsheet'],
                    'items' => ['label' => 'Rincian Barang ('.$transaction->items->count().')', 'icon' => 'list-ordered'],
                    'photos' => ['label' => 'Foto dan Lampiran ('.($transaction->attachments->count() + $transaction->documentAttachments->count()).')', 'icon' => 'camera'],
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

    {{-- Active Tab Content --}}
    <div class="-mt-6 rounded-b-xl border border-slate-200/80 bg-white p-5 shadow-xs">
        {{-- TAB 1: INFORMASI BKP --}}
        @if ($activeTab === 'bkp')
            <div class="space-y-5">
                {{-- Dropdown Ganti Penyedia terintegrasi di Informasi BKP --}}
                <div class="rounded-lg border border-slate-200/80 bg-slate-50/60 p-4 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs font-semibold text-slate-800">Penyedia / Penerima Honor</p>
                        <a
                            href="{{ route('master-data.index') }}"
                            class="inline-flex items-center gap-1 text-[11px] font-medium text-indigo-600 hover:text-indigo-700"
                        >
                            <span>Edit data penyedia di Menu Penyedia</span>
                            <x-ui.icon name="arrow-up-right" class="h-3 w-3" />
                        </a>
                    </div>

                    <x-ui.penyedia-picker
                        :catalog="$penyediaComboboxItems"
                        :currentId="$transaction->penyedia_id"
                        :currentNama="$transaction->penyedia?->nama"
                        :currentTipe="$transaction->penyedia?->tipe"
                        onSelectExpr="$wire.assignPenyedia(item ? item.id : null)"
                    />

                    @if ($transaction->penyedia)
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-slate-600">
                            <span>Tipe: <strong class="text-slate-800">{{ $transaction->penyedia->isPerorangan() ? 'Perorangan (Honor)' : 'Toko' }}</strong></span>
                            @if ($transaction->penyedia->hp)
                                <span>HP: <strong class="text-slate-800">{{ $transaction->penyedia->hp }}</strong></span>
                            @endif
                            @if ($transaction->penyedia->npwp)
                                <span>NPWP: <strong class="text-slate-800">{{ $transaction->penyedia->npwp }}</strong></span>
                            @endif
                            @if ($transaction->penyedia->address)
                                <span>Alamat: <strong class="text-slate-800">{{ $transaction->penyedia->address }}</strong></span>
                            @endif
                        </div>
                    @endif
                </div>

                <form wire:submit="saveBkp" class="space-y-5">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-ui.input wire:model="bkp_receipt_number" name="bkp_receipt_number" label="Nomor Bukti (BPU)" placeholder="Contoh: BPU01" />
                        <x-ui.input wire:model="nota_no_nota" name="nota_no_nota" label="Nomor Nota / Tanda Terima" hint="Default sama dengan Nomor Bukti (BPU)." />
                        <x-ui.input wire:model="bkp_transaction_date" name="bkp_transaction_date" type="date" label="Tanggal Transaksi" required />
                        <x-ui.input wire:model="bkp_amount" name="bkp_amount" type="number" step="1" label="Nilai Transaksi (Rp)" required />

                        <div class="sm:col-span-2">
                            <label for="bkp-description" class="mb-1.5 block text-xs font-medium text-slate-700">
                                Uraian Transaksi <span class="text-rose-500">*</span>
                            </label>
                            <textarea
                                id="bkp-description"
                                wire:model="bkp_description"
                                rows="2"
                                required
                                class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 focus:outline-none"
                            ></textarea>
                            @error('bkp_description')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <x-ui.input wire:model="bkp_kode_rekening" name="bkp_kode_rekening" label="Kode Rekening" placeholder="5.1.02.xx.xx.xxxx" />
                        <x-ui.input wire:model="bkp_nama_rekening" name="bkp_nama_rekening" label="Nama Rekening Belanja" />
                        <x-ui.input wire:model="bkp_sumber_dana" name="bkp_sumber_dana" label="Sumber Dana / Anggaran" />
                        <x-ui.input wire:model="bkp_uraian_kegiatan" name="bkp_uraian_kegiatan" label="Informasi Kegiatan / Program RAPBS" />
                    </div>

                    @if (!empty($transaction->source_snapshot['kas_umum']))
                        <div class="rounded-lg border border-slate-200/80 bg-slate-50/70 p-3.5 text-xs text-slate-600">
                            <p class="font-semibold text-slate-800">Referensi Data Asli ARKAS (Snapshot Tidak Berubah)</p>
                            <p class="mt-1">
                                No. Bukti: <span class="font-medium">{{ $transaction->source_snapshot['kas_umum']['no_bukti'] ?? '-' }}</span> •
                                Tanggal: <span class="font-medium">{{ \App\Support\Format::tanggal($transaction->source_snapshot['kas_umum']['tanggal_transaksi'] ?? null) }}</span> •
                                Nominal: <span class="font-medium">{{ \App\Support\Format::rupiah($transaction->source_snapshot['kas_umum']['saldo'] ?? 0) }}</span> •
                                Uraian: <span class="font-medium">{{ $transaction->source_snapshot['kas_umum']['uraian'] ?? '-' }}</span>
                            </p>
                        </div>
                    @endif

                    <div class="flex justify-end border-t border-slate-100 pt-4">
                        <x-ui.button type="submit" variant="primary" icon="save">
                            Simpan Informasi BKP
                        </x-ui.button>
                    </div>
                </form>
            </div>
        @endif

        {{-- TAB 2: RINCIAN BARANG --}}
        @if ($activeTab === 'items')
            <div class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">Daftar Rincian Barang / Jasa</h3>
                        <p class="text-xs text-slate-500">Total item dihitung terpisah dan dapat disesuaikan secara manual.</p>
                    </div>
                    <x-ui.button variant="primary" size="sm" icon="plus" wire:click="openAddItemModal">
                        Tambah Barang
                    </x-ui.button>
                </div>

                @if ($transaction->items->isEmpty())
                    <x-ui.empty-state
                        compact
                        icon="package-open"
                        title="Belum ada rincian barang"
                        description="Tambahkan minimal 1 item rincian barang agar nota pembelian siap dicetak."
                    />
                @else
                    <x-ui.table>
                        <x-slot:head>
                            <x-ui.table.th>Nama Barang / Uraian</x-ui.table.th>
                            <x-ui.table.th align="right">Volume</x-ui.table.th>
                            <x-ui.table.th>Satuan</x-ui.table.th>
                            <x-ui.table.th align="right">Harga Satuan</x-ui.table.th>
                            <x-ui.table.th align="right">Subtotal</x-ui.table.th>
                            <x-ui.table.th align="right">Aksi</x-ui.table.th>
                        </x-slot:head>

                        @foreach ($transaction->items as $item)
                            <x-ui.table.row wire:key="item-{{ $item->id }}">
                                <x-ui.table.td class="font-medium text-slate-900">{{ $item->item_name }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric>{{ rtrim(rtrim(number_format((float) $item->quantity, 3, ',', '.'), '0'), ',') }}</x-ui.table.td>
                                <x-ui.table.td>{{ $item->unit ?: '-' }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric>{{ \App\Support\Format::rupiah($item->unit_price) }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="font-semibold text-slate-900">{{ \App\Support\Format::rupiah($item->subtotal) }}</x-ui.table.td>
                                <x-ui.table.td align="right" class="whitespace-nowrap">
                                    <x-ui.button variant="ghost" size="xs" icon="pencil" wire:click="openEditItemModal({{ $item->id }})">
                                        Edit
                                    </x-ui.button>
                                    <x-ui.button
                                        variant="ghost"
                                        size="xs"
                                        icon="trash-2"
                                        class="text-rose-600 hover:bg-rose-50"
                                        wire:click="deleteItem({{ $item->id }})"
                                        wire:confirm="Hapus item rincian ini?"
                                    >
                                        Hapus
                                    </x-ui.button>
                                </x-ui.table.td>
                            </x-ui.table.row>
                        @endforeach

                        <x-slot:footer>
                            <div class="flex items-center justify-between text-xs font-semibold text-slate-800">
                                <span>Total Rincian Barang ({{ $transaction->items->count() }} item)</span>
                                <span class="tabular-nums">{{ \App\Support\Format::rupiah($transaction->items->sum('subtotal')) }}</span>
                            </div>
                        </x-slot:footer>
                    </x-ui.table>
                @endif
            </div>
        @endif

        {{-- TAB 3: FOTO DOKUMENTASI --}}
        @if ($activeTab === 'photos')
            <div class="space-y-6">
                <form wire:submit="uploadPhotos" class="space-y-3 rounded-xl border border-slate-200/80 bg-slate-50/60 p-4">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label for="photo-upload-input" class="mb-1.5 block text-xs font-medium text-slate-700">
                                Unggah Foto Dokumentasi (JPG, PNG, WEBP • Maks. 10 MB/file)
                            </label>
                            <input
                                id="photo-upload-input"
                                type="file"
                                wire:model="photoUploads"
                                multiple
                                accept="image/jpeg,image/png,image/webp"
                                class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100"
                            >
                            @error('photoUploads') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            @error('photoUploads.*') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>

                        <x-ui.input
                            wire:model="photoUploadDescription"
                            name="photoUploadDescription"
                            label="Keterangan Foto (Opsional)"
                            placeholder="Contoh: Foto nota fisik atau dokumentasi barang"
                        />
                    </div>

                    <div class="flex items-center justify-between">
                        <span wire:loading wire:target="photoUploads" class="text-xs text-indigo-600">Mengunggah gambar...</span>
                        <div class="ml-auto">
                            <x-ui.button type="submit" variant="primary" size="sm" icon="upload" wire:loading.attr="disabled" wire:target="photoUploads,uploadPhotos">
                                Simpan Foto
                            </x-ui.button>
                        </div>
                    </div>
                </form>

                @if ($transaction->attachments->isEmpty())
                    <x-ui.empty-state
                        compact
                        icon="image"
                        title="Belum ada foto dokumentasi"
                        description="Unggah foto nota fisik atau barang/kegiatan untuk melengkapi paket dokumentasi."
                    />
                @else
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($transaction->attachments as $att)
                            <div wire:key="att-{{ $att->id }}" class="overflow-hidden rounded-xl border border-slate-200/80 bg-white shadow-xs">
                                <button
                                    type="button"
                                    wire:click="openPhotoPreview({{ $att->id }})"
                                    class="block aspect-video w-full overflow-hidden bg-slate-100 focus:outline-none"
                                >
                                    <img
                                        src="{{ route('transaksi.attachments.show', [$transaction, $att]) }}"
                                        alt="{{ $att->description ?: $att->original_filename }}"
                                        class="h-full w-full object-cover transition-transform duration-200 hover:scale-105"
                                    >
                                </button>

                                <div class="space-y-2.5 p-3">
                                    <div class="flex items-center justify-between gap-2 text-[11px] text-slate-400">
                                        <span class="truncate font-medium text-slate-600">{{ $att->original_filename }}</span>
                                        <span>Urutan #{{ $loop->iteration }}</span>
                                    </div>

                                    <div class="flex items-center gap-1.5">
                                        <input
                                            type="text"
                                            wire:model="photoDescriptions.{{ $att->id }}"
                                            placeholder="Tambahkan keterangan..."
                                            class="h-8 w-full rounded-md border border-slate-200 px-2.5 text-xs text-slate-800 focus:border-indigo-500 focus:outline-none"
                                        >
                                        <x-ui.button variant="secondary" size="xs" wire:click="savePhotoDescription({{ $att->id }})">
                                            Simpan
                                        </x-ui.button>
                                    </div>

                                    <div class="flex items-center justify-between border-t border-slate-100 pt-2">
                                        <div class="inline-flex items-center gap-1">
                                            <x-ui.button variant="ghost" size="xs" icon="arrow-up" wire:click="movePhotoUp({{ $att->id }})" :disabled="$loop->first" title="Geser naik" />
                                            <x-ui.button variant="ghost" size="xs" icon="arrow-down" wire:click="movePhotoDown({{ $att->id }})" :disabled="$loop->last" title="Geser turun" />
                                        </div>

                                        <x-ui.button
                                            variant="ghost"
                                            size="xs"
                                            icon="trash-2"
                                            class="text-rose-600 hover:bg-rose-50"
                                            wire:click="deletePhoto({{ $att->id }})"
                                            wire:confirm="Hapus foto dokumentasi ini?"
                                        >
                                            Hapus
                                        </x-ui.button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- FR-12: Section Lampiran Dokumen Kustom (BAST dll.) --}}
                <div class="border-t border-slate-200 pt-6 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900">Lampiran Dokumen</h3>
                            <p class="text-xs text-slate-500">
                                Buat dokumen tambahan dari template kustom (mis. BAST). Otomatis ikut tergabung saat Generate Dokumen &amp; Generate Semua.
                            </p>
                        </div>

                        <x-ui.button variant="primary" size="sm" icon="plus" wire:click="openAddCustomAttachmentModal">
                            Tambah Lampiran Dokumen
                        </x-ui.button>
                    </div>

                    @if ($transaction->documentAttachments->isEmpty())
                        <x-ui.empty-state
                            compact
                            icon="file-plus"
                            title="Belum ada lampiran dokumen kustom"
                            description="Tambahkan BAST atau dokumen pendukung kustom lain jika transaksi ini memerlukannya."
                        />
                    @else
                        <div class="divide-y divide-slate-100 rounded-xl border border-slate-200/80 bg-white">
                            @foreach ($transaction->documentAttachments as $docAtt)
                                <div wire:key="doc-att-{{ $docAtt->id }}" class="flex flex-col gap-3 p-3.5 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <p class="text-xs font-semibold text-slate-900">
                                            {{ $docAtt->template?->template_name ?? $docAtt->title }}
                                        </p>
                                        <p class="mt-0.5 text-[11px] text-slate-500">
                                            Dibuat: {{ \App\Support\Format::tanggal($docAtt->created_at) }}
                                            {{ $docAtt->created_at?->timezone('Asia/Jakarta')->format('H:i') }} WIB
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <x-ui.button
                                            href="{{ route('transaksi.document-attachments.show', [$transaction, $docAtt]) }}"
                                            target="_blank"
                                            variant="secondary"
                                            size="xs"
                                            icon="eye"
                                        >
                                            Lihat
                                        </x-ui.button>
                                        <x-ui.button
                                            href="{{ route('transaksi.document-attachments.show', [$transaction, $docAtt, 'download' => 1]) }}"
                                            variant="secondary"
                                            size="xs"
                                            icon="download"
                                        >
                                            Unduh
                                        </x-ui.button>
                                        <x-ui.button
                                            variant="ghost"
                                            size="xs"
                                            icon="trash-2"
                                            class="text-rose-600 hover:bg-rose-50"
                                            wire:click="deleteCustomAttachment({{ $docAtt->id }})"
                                            wire:confirm="Hapus lampiran dokumen ini?"
                                        >
                                            Hapus
                                        </x-ui.button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>

    {{-- Audit Trail Card --}}
    <x-ui.card title="Riwayat Audit Perubahan" subtitle="Mencatat setiap perubahan BKP, nota, rincian barang, foto, dan reset ARKAS." :padding="false">
        @if ($transaction->audits->isEmpty())
            <div class="p-5">
                <x-ui.empty-state compact icon="history" title="Belum ada riwayat perubahan" />
            </div>
        @else
            <x-ui.table class="rounded-none border-0">
                <x-slot:head>
                    <x-ui.table.th>Waktu</x-ui.table.th>
                    <x-ui.table.th>Aksi</x-ui.table.th>
                    <x-ui.table.th>Ringkasan Perubahan</x-ui.table.th>
                </x-slot:head>

                @foreach ($transaction->audits->take(10) as $audit)
                    <x-ui.table.row wire:key="audit-{{ $audit->id }}">
                        <x-ui.table.td class="whitespace-nowrap text-xs text-slate-500">
                            {{ \App\Support\Format::tanggal($audit->created_at) }}
                            {{ $audit->created_at?->timezone('Asia/Jakarta')->format('H:i:s') }}
                        </x-ui.table.td>
                        <x-ui.table.td class="whitespace-nowrap">
                            <x-ui.badge variant="{{ $audit->action === 'reset_to_arkas' ? 'warning' : 'neutral' }}">
                                {{ $audit->action }}
                            </x-ui.badge>
                        </x-ui.table.td>
                        <x-ui.table.td class="text-xs text-slate-600">
                            {{ $audit->new_values ? implode(', ', array_keys($audit->new_values)) : '-' }}
                        </x-ui.table.td>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>

    {{-- Modal Generate / Detail Dokumen --}}
    <x-ui.modal
        wire:model="showGenerateModal"
        :title="$generatedDocument ? 'Detail Dokumen Transaksi' : 'Generate Dokumen Transaksi'"
        :subtitle="$branchInfo['label']"
        :maxWidth="$showGeneratePreview ? '3xl' : 'lg'"
    >
        <form wire:submit="generateDocument" class="space-y-4">
            <div class="grid grid-cols-1 gap-3 {{ $branchInfo['tipe'] === 'perorangan' ? '' : 'sm:grid-cols-2' }}">
                <x-ui.input
                    wire:model="generateDocNumber"
                    name="generateDocNumber"
                    :label="$branchInfo['tipe'] === 'perorangan' ? 'No. Tanda Terima Honor (Default = No. Bukti)' : 'No. Nota (Default = No. Bukti)'"
                    hint="Terisi otomatis dari nomor bukti dan dapat diubah."
                />

                @if ($branchInfo['tipe'] !== 'perorangan')
                    <x-ui.select
                        wire:model="generateNotaStyle"
                        name="generateNotaStyle"
                        label="Gaya Template Nota"
                        :options="[
                            'sederhana' => 'Nota Sederhana',
                            'kop_toko' => 'Nota dengan Kop Toko',
                            'identitas_penyedia' => 'Identitas Penyedia Lengkap',
                        ]"
                    />
                @endif
            </div>

            @if ($branchInfo['tipe'] !== 'perorangan')
                <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 text-xs">
                    <p class="font-semibold text-slate-800">Dokumen Pelengkap (Opsional — Ceklis jika disertakan dalam Generate PDF)</p>
                    <div class="mt-2 flex flex-wrap gap-4">
                        <label class="inline-flex items-center gap-2 font-medium text-slate-700">
                            <input type="checkbox" wire:model.live="includeBast" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span>BAST (Serah Terima)</span>
                        </label>
                        <label class="inline-flex items-center gap-2 font-medium text-slate-700">
                            <input type="checkbox" wire:model.live="includeSuratPesanan" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span>Surat Pesanan</span>
                        </label>
                        <label class="inline-flex items-center gap-2 font-medium text-slate-700">
                            <input type="checkbox" wire:model.live="includeSuratPenawaran" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span>Surat Penawaran</span>
                        </label>
                    </div>
                </div>
            @endif

            @if ($showGeneratePreview && $generatePreviewHtml)
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-100">
                    <iframe title="Pratinjau Dokumen PDF" srcdoc="{{ $generatePreviewHtml }}" class="h-80 w-full border-0"></iframe>
                </div>
            @endif

            @if ($generatedDocument)
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-900 space-y-2">
                    <div>
                        <p class="font-semibold">Dokumen PDF sudah tersedia untuk diunduh.</p>
                        @if ($generatedDocument->generated_at)
                            <p class="mt-0.5 text-[11px] text-emerald-700">
                                Terakhir digenerate: {{ $generatedDocument->generated_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                            </p>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        <x-ui.button
                            href="{{ route('transaksi.documents.download', [$transaction, $generatedDocument, 'variant' => 'bkp']) }}"
                            variant="secondary"
                            size="xs"
                            icon="file-text"
                        >
                            BKP Saja
                        </x-ui.button>
                        <x-ui.button
                            href="{{ route('transaksi.documents.download', [$transaction, $generatedDocument, 'variant' => 'nota']) }}"
                            variant="secondary"
                            size="xs"
                            icon="receipt"
                        >
                            {{ $branchInfo['tipe'] === 'perorangan' ? 'Honor Saja' : 'Nota Saja' }}
                        </x-ui.button>
                        @if (in_array('bast', $generatedVariants, true))
                            <x-ui.button
                                href="{{ route('transaksi.documents.download', [$transaction, $generatedDocument, 'variant' => 'bast']) }}"
                                variant="secondary"
                                size="xs"
                                icon="file-check"
                            >
                                BAST
                            </x-ui.button>
                        @endif
                        @if (in_array('surat_pesanan', $generatedVariants, true))
                            <x-ui.button
                                href="{{ route('transaksi.documents.download', [$transaction, $generatedDocument, 'variant' => 'surat_pesanan']) }}"
                                variant="secondary"
                                size="xs"
                                icon="shopping-bag"
                            >
                                Surat Pesanan
                            </x-ui.button>
                        @endif
                        @if (in_array('surat_penawaran', $generatedVariants, true))
                            <x-ui.button
                                href="{{ route('transaksi.documents.download', [$transaction, $generatedDocument, 'variant' => 'surat_penawaran']) }}"
                                variant="secondary"
                                size="xs"
                                icon="file-spreadsheet"
                            >
                                Surat Penawaran
                            </x-ui.button>
                        @endif
                        <x-ui.button
                            href="{{ route('transaksi.documents.download', [$transaction, $generatedDocument, 'variant' => 'zip']) }}"
                            variant="secondary"
                            size="xs"
                            icon="archive"
                        >
                            ZIP (PDF + Foto)
                        </x-ui.button>
                        @if ($hasDocxTemplates)
                            <x-ui.button
                                href="{{ route('transaksi.documents.download-docx', $transaction) }}"
                                variant="secondary"
                                size="xs"
                                icon="file-text"
                            >
                                Word (.docx)
                            </x-ui.button>
                        @endif
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                <x-ui.button type="button" variant="ghost" size="sm" icon="eye" wire:click="toggleGeneratePreview">
                    {{ $showGeneratePreview ? 'Tutup Pratinjau' : 'Pratinjau' }}
                </x-ui.button>

                <div class="flex flex-wrap justify-end gap-2">
                    <x-ui.button variant="secondary" x-on:click="open = false">Tutup</x-ui.button>
                    <x-ui.button
                        type="submit"
                        :variant="$generatedDocument ? 'secondary' : 'primary'"
                        :icon="$generatedDocument ? 'refresh-cw' : 'file-check-2'"
                    >
                        {{ $generatedDocument ? 'Generate Ulang' : 'Generate PDF' }}
                    </x-ui.button>
                    @if ($generatedDocument)
                        <x-ui.button
                            href="{{ route('transaksi.documents.download', [$transaction, $generatedDocument]) }}"
                            variant="success"
                            icon="download"
                        >
                            Download
                        </x-ui.button>
                    @endif
                </div>
            </div>
        </form>
    </x-ui.modal>

    {{-- Modal Tambah / Edit Rincian Barang --}}
    <x-ui.modal
        wire:model="showItemModal"
        :title="$editingItemId ? 'Edit Rincian Barang' : 'Tambah Rincian Barang'"
        maxWidth="md"
    >
        <form wire:submit="saveItem" class="space-y-4">
            <x-ui.input wire:model="item_name" name="item_name" label="Nama Barang / Jasa" required />

            <div class="grid grid-cols-2 gap-3">
                <x-ui.input wire:model="item_quantity" name="item_quantity" type="number" step="0.001" label="Volume" required />
                <x-ui.input wire:model="item_unit" name="item_unit" label="Satuan" placeholder="Pcs / Rim / Unit" />
            </div>

            <div class="grid grid-cols-2 gap-3">
                <x-ui.input wire:model="item_unit_price" name="item_unit_price" type="number" step="1" label="Harga Satuan (Rp)" required />
                <x-ui.input wire:model="item_subtotal" name="item_subtotal" type="number" step="1" label="Subtotal (Opsional, otomatis jika 0)" />
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                <x-ui.button variant="secondary" x-on:click="open = false">Batal</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="save">Simpan Barang</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    {{-- Modal Tambah Lampiran Dokumen Kustom (FR-12) --}}
    <x-ui.modal
        wire:model="showCustomAttachmentModal"
        title="Tambah Lampiran Dokumen"
        maxWidth="lg"
    >
        @if ($customTemplates->isEmpty())
            <div class="space-y-3 py-2 text-xs text-slate-600">
                <p>Belum ada template dokumen kustom untuk lembaga ini.</p>
                <x-ui.button href="{{ route('dokumen.index') }}" variant="primary" size="sm" icon="plus">
                    Buat Template Kustom di Menu Dokumen
                </x-ui.button>
            </div>
        @else
            <form wire:submit="saveCustomAttachment" class="space-y-4">
                <x-ui.select
                    wire:model.live="customAttachmentTemplateId"
                    name="customAttachmentTemplateId"
                    label="Pilih Template Dokumen"
                    placeholder="— Pilih Template —"
                    :options="$customTemplates->pluck('template_name', 'id')->all()"
                    required
                />

                @if ($selectedCustomTemplate && !empty($selectedCustomTemplate->field_schema))
                    <div class="space-y-3 rounded-lg border border-slate-200/80 bg-slate-50/70 p-4">
                        @foreach ($selectedCustomTemplate->field_schema as $field)
                            @php
                                $fKey = $field['key'] ?? '';
                                $fLabel = $field['label'] ?? $fKey;
                                $fType = $field['type'] ?? 'text';
                                $fRequired = ! empty($field['required']);
                            @endphp
                            @if ($fType === 'textarea')
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">
                                        {{ $fLabel }} @if ($fRequired)<span class="text-rose-500">*</span>@endif
                                    </label>
                                    <textarea
                                        wire:model="customAttachmentData.{{ $fKey }}"
                                        rows="3"
                                        @required($fRequired)
                                        class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-indigo-500 focus:outline-none"
                                    ></textarea>
                                    @error("customAttachmentData.{$fKey}")
                                        <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            @else
                                <x-ui.input
                                    wire:model="customAttachmentData.{{ $fKey }}"
                                    name="customAttachmentData.{{ $fKey }}"
                                    type="{{ $fType === 'date' ? 'date' : ($fType === 'number' ? 'number' : 'text') }}"
                                    :label="$fLabel"
                                    :required="$fRequired"
                                />
                            @endif
                        @endforeach
                    </div>
                @endif

                <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                    <x-ui.button variant="secondary" x-on:click="open = false">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="file-check-2">Generate &amp; Lampirkan</x-ui.button>
                </div>
            </form>
        @endif
    </x-ui.modal>

    {{-- Modal Preview Foto --}}
    <x-ui.modal
        wire:model="showPreviewModal"
        :title="$previewPhoto?->description ?: ($previewPhoto?->original_filename ?? 'Pratinjau Foto')"
        maxWidth="3xl"
    >
        @if ($previewPhoto)
            <div class="overflow-hidden rounded-lg bg-slate-900/5">
                <img
                    src="{{ route('transaksi.attachments.show', [$transaction, $previewPhoto]) }}"
                    alt="{{ $previewPhoto->description ?: $previewPhoto->original_filename }}"
                    class="mx-auto max-h-[70vh] w-auto object-contain"
                >
            </div>
        @endif
    </x-ui.modal>
</div>
