<div
    class="space-y-6"
    x-data="{
        pageSize: @js($perPage),
        init() {
            const saved = localStorage.getItem('txTablePageSize');
            if (saved && ['10', '25', '50', '100', 'all'].includes(saved) && saved !== this.pageSize) {
                this.pageSize = saved;
                $wire.setPageSize(saved);
            }
        },
        changePageSize(val) {
            this.pageSize = val;
            localStorage.setItem('txTablePageSize', val);
            $wire.setPageSize(val);
        }
    }"
>
    @if ($activeInstitutionId === null)
        <x-ui.card>
            <x-ui.empty-state
                icon="building-2"
                title="Belum ada lembaga aktif"
                description="Tambahkan lembaga terlebih dahulu atau impor file database ARKAS untuk mulai mengelola transaksi."
            >
                <x-slot:action>
                    <div class="flex flex-wrap justify-center gap-2">
                        <x-ui.button href="{{ route('lembaga.index') }}" variant="secondary" icon="building-2">
                            Kelola Lembaga
                        </x-ui.button>
                        <x-ui.button href="{{ route('arkas.index') }}" variant="primary" icon="database">
                            Impor Data ARKAS
                        </x-ui.button>
                    </div>
                </x-slot:action>
            </x-ui.empty-state>
        </x-ui.card>
    @else
        {{-- Banner Transaksi Perlu Review Penyedia (FR-8 3.2) --}}
        @if ($needsReviewCount > 0)
            <div class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-2.5">
                    <x-ui.icon name="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                    <div>
                        <p class="font-semibold">{{ $needsReviewCount }} transaksi perlu review penyedia</p>
                        <p class="mt-0.5 text-amber-800">
                            Ditemukan perbedaan penyedia antar rincian barang saat restrukturisasi per No. Bukti. Silakan pilih penyedia yang benar dari dropdown.
                        </p>
                    </div>
                </div>
                <label class="inline-flex shrink-0 cursor-pointer items-center gap-2 rounded-lg border border-amber-300 bg-white px-3 py-1.5 font-semibold text-amber-900">
                    <input type="checkbox" wire:model.live="onlyNeedsReview" class="h-3.5 w-3.5 rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                    <span>Tampilkan yang perlu review</span>
                </label>
            </div>
        @endif

        {{-- Filter Card --}}
        <x-ui.card title="Filter &amp; Pencarian Transaksi" subtitle="Satu baris mewakili satu Nomor Bukti (header) beserta seluruh rincian barangnya.">
            <x-slot:actions>
                @if ($search !== '' || $dateFrom !== '' || $dateTo !== '' || $filterYear !== '' || $filterPenyediaId !== '' || $filterTipe !== '' || $onlyNeedsReview || $sortField !== 'receipt_number' || $sortDirection !== 'asc')
                    <x-ui.button variant="ghost" size="sm" icon="rotate-ccw" wire:click="resetFilters">
                        Reset Filter
                    </x-ui.button>
                @endif
            </x-slot:actions>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                <x-ui.input
                    wire:model.live.debounce.300ms="search"
                    label="Pencarian"
                    placeholder="No. bukti, uraian, penyedia..."
                    icon="search"
                />

                <x-ui.select
                    wire:model.live="filterYear"
                    label="Tahun Anggaran"
                    placeholder="Semua Tahun"
                    :options="$years"
                />

                <x-ui.input
                    wire:model.live="dateFrom"
                    type="date"
                    label="Dari Tanggal"
                />

                <x-ui.input
                    wire:model.live="dateTo"
                    type="date"
                    label="Sampai Tanggal"
                />

                <x-ui.select
                    wire:model.live="filterTipe"
                    label="Tipe Penyedia"
                    placeholder="Semua Tipe"
                    :options="['toko' => 'Toko (Nota)', 'perorangan' => 'Perorangan (Honor)']"
                />

                <x-ui.select
                    wire:model.live="filterPenyediaId"
                    label="Penyedia"
                    placeholder="Semua Penyedia"
                    :options="$penyediaFilterOptions"
                />
            </div>
        </x-ui.card>

        {{-- Bulk Actions Bar --}}
        @if (count($selectedIds) > 0)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-xs text-indigo-900">
                <span class="font-semibold">
                    {{ count($selectedIds) }} transaksi dipilih
                </span>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button
                        variant="secondary"
                        size="xs"
                        icon="rotate-ccw"
                        wire:click="bulkResetToArkas"
                        wire:confirm="Kembalikan transaksi yang dipilih ke data asli snapshot ARKAS?"
                    >
                        Reset ke Asli ARKAS
                    </x-ui.button>
                </div>
            </div>
        @endif

        {{-- Table Card --}}
        <x-ui.card :padding="false">
            <x-slot:header>
                <div class="flex w-full flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900">Daftar Transaksi BKP (per No. Bukti)</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Dropdown penyedia menampilkan tipe Toko secara default (gunakan toggle "Tampilkan Perorangan" di dalam dropdown jika ingin memilih honor).
                        </p>
                    </div>

                    {{-- FR-2 & FR-11: Generate Semua + Input/Impor Manual (khusus Non-ARKAS) + Page Size --}}
                    <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
                        @if ($isManualMode)
                            <x-ui.button
                                variant="secondary"
                                size="sm"
                                icon="file-spreadsheet"
                                href="{{ route('lembaga.index', ['tab' => 'arkas']) }}"
                            >
                                Impor Excel
                            </x-ui.button>
                            <x-ui.button
                                variant="success"
                                size="sm"
                                icon="plus"
                                wire:click="openCreateManualModal"
                            >
                                Tambah Transaksi
                            </x-ui.button>
                        @endif

                        <x-ui.button
                            variant="primary"
                            size="sm"
                            icon="files"
                            wire:click="openBatchGenerateModal"
                        >
                            {{ count($selectedIds) > 0 ? 'Generate Semua ('.count($selectedIds).')' : 'Generate Semua' }}
                        </x-ui.button>

                        <div class="flex items-center gap-2">
                            <label for="tx-page-size" class="whitespace-nowrap font-medium">Baris per halaman:</label>
                            <select
                                id="tx-page-size"
                                x-model="pageSize"
                                x-on:change="changePageSize($event.target.value)"
                                class="h-8 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-medium text-slate-800 focus:border-indigo-500 focus:outline-none"
                            >
                                <option value="10">10</option>
                                <option value="25">25</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                                <option value="all">Semua</option>
                            </select>
                        </div>
                    </div>
                </div>
            </x-slot:header>

            @if ($transactions->isEmpty())
                <div class="p-6">
                    <x-ui.empty-state
                        icon="receipt-text"
                        title="Tidak ada transaksi ditemukan"
                        :description="$isManualMode
                            ? 'Belum ada transaksi belanja untuk lembaga Non-ARKAS ini. Tambahkan transaksi manual atau impor dari template Excel.'
                            : 'Belum ada transaksi impor ARKAS untuk lembaga ini atau tidak ada data yang cocok dengan filter.'"
                    >
                        <x-slot:action>
                            @if ($isManualMode)
                                <div class="flex flex-wrap justify-center gap-2">
                                    <x-ui.button variant="primary" icon="plus" wire:click="openCreateManualModal">
                                        Tambah Transaksi Manual
                                    </x-ui.button>
                                    <x-ui.button href="{{ route('lembaga.index', ['tab' => 'arkas']) }}" variant="secondary" icon="file-spreadsheet">
                                        Impor Excel (.xlsx)
                                    </x-ui.button>
                                </div>
                            @else
                                <x-ui.button href="{{ route('arkas.index') }}" variant="primary" icon="database">
                                    Impor Database ARKAS
                                </x-ui.button>
                            @endif
                        </x-slot:action>
                    </x-ui.empty-state>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200/80 text-left text-sm">
                        <thead class="bg-slate-50/80 text-xs font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="w-10 px-4 py-3">
                                    <input
                                        type="checkbox"
                                        wire:model.live="selectPage"
                                        aria-label="Pilih semua baris di halaman ini"
                                        class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    >
                                </th>

                                <th class="whitespace-nowrap px-4 py-3">
                                    <button type="button" wire:click="sortBy('receipt_number')" class="inline-flex items-center gap-1 hover:text-slate-800">
                                        <span>No. Bukti</span>
                                        <x-ui.icon name="arrow-up-down" class="h-3 w-3" />
                                    </button>
                                </th>

                                <th class="whitespace-nowrap px-4 py-3">
                                    <button type="button" wire:click="sortBy('transaction_date')" class="inline-flex items-center gap-1 hover:text-slate-800">
                                        <span>Tanggal</span>
                                        <x-ui.icon name="arrow-up-down" class="h-3 w-3" />
                                    </button>
                                </th>

                                <th class="px-4 py-3">Uraian</th>
                                <th class="min-w-[260px] px-4 py-3">Penyedia</th>

                                <th class="whitespace-nowrap px-4 py-3 text-right">
                                    <button type="button" wire:click="sortBy('amount')" class="inline-flex items-center gap-1 hover:text-slate-800">
                                        <span>Total</span>
                                        <x-ui.icon name="arrow-up-down" class="h-3 w-3" />
                                    </button>
                                </th>

                                <th class="whitespace-nowrap px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-slate-100 bg-white text-slate-700">
                            @foreach ($transactions as $tx)
                                @php
                                    $currentPenyedia = $tx->penyedia;
                                    $latestGeneration = $tx->documentGenerations->sortByDesc('id')->first();
                                @endphp
                                <tr wire:key="tx-row-{{ $tx->id }}" @class([
                                    'transition-colors hover:bg-slate-50/80',
                                    'bg-amber-50/40' => $tx->butuh_review_penyedia,
                                ])>
                                    <td class="px-4 py-3 align-middle">
                                        <input
                                            type="checkbox"
                                            value="{{ $tx->id }}"
                                            wire:model.live="selectedIds"
                                            aria-label="Pilih transaksi {{ $tx->receipt_number }}"
                                            class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                        >
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-3 align-middle">
                                        <span class="font-medium text-slate-900">{{ $tx->receipt_number ?: '-' }}</span>
                                        @if ($tx->butuh_review_penyedia)
                                            <span class="block text-[10px] font-semibold text-amber-700">Perlu review penyedia</span>
                                        @elseif (!empty($tx->manual_data))
                                            <span class="block text-[10px] font-medium text-indigo-600">Diedit manual</span>
                                        @endif
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-3 align-middle text-xs">
                                        {{ \App\Support\Format::tanggal($tx->transaction_date) }}
                                    </td>

                                    <td class="px-4 py-3 align-middle">
                                        <p class="max-w-xs truncate font-medium text-slate-800" title="{{ $tx->description }}">
                                            {{ $tx->description }}
                                        </p>
                                        <p class="text-[11px] text-slate-400">
                                            {{ $tx->items->count() }} rincian barang
                                        </p>
                                    </td>

                                    {{-- FR-6 & FR-7: Combobox Penyedia (Default Toko, pengecualian jika nilai aktif Perorangan) --}}
                                    <td class="px-4 py-3 align-middle">
                                        <x-ui.penyedia-picker
                                            :catalog="$penyediaComboboxItems"
                                            :currentId="$tx->penyedia_id"
                                            :currentNama="$currentPenyedia?->nama"
                                            :currentTipe="$currentPenyedia?->tipe"
                                            onSelectExpr="$wire.quickAssignPenyedia({{ $tx->id }}, item ? item.id : null)"
                                        />
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-3 text-right align-middle font-medium text-slate-900 tabular-nums">
                                        {{ \App\Support\Format::rupiah($tx->amount) }}
                                    </td>

                                    <td class="whitespace-nowrap px-4 py-3 text-right align-middle">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            @if ($latestGeneration)
                                                <x-ui.button
                                                    variant="success"
                                                    size="xs"
                                                    icon="file-check-2"
                                                    wire:click="openGenerateModal({{ $tx->id }})"
                                                >
                                                    Detail
                                                </x-ui.button>
                                            @else
                                                <x-ui.button
                                                    variant="primary"
                                                    size="xs"
                                                    icon="file-text"
                                                    wire:click="openGenerateModal({{ $tx->id }})"
                                                >
                                                    Generate
                                                </x-ui.button>
                                            @endif
                                            <x-ui.button href="{{ route('transaksi.show', $tx) }}" variant="secondary" size="xs" icon="eye">
                                                Lihat
                                            </x-ui.button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- FR-3: Pagination menempel alami di bawah tabel, tanpa auto-scroll --}}
                @if ($transactions->hasPages() || $transactions->total() > 0)
                    <div class="border-t border-slate-100 px-5 py-3">
                        @if ($transactions->hasPages())
                            {{ $transactions->links('vendor.livewire.tailwind-no-scroll') }}
                        @else
                            <p class="text-xs text-slate-500">
                                Menampilkan seluruh <span class="font-medium text-slate-700">{{ $transactions->total() }}</span> No. Bukti transaksi
                            </p>
                        @endif
                    </div>
                @endif
            @endif
        </x-ui.card>
    @endif

    {{-- Modal Generate / Detail Dokumen (FR-4 Branching + FR-5 Prefill No. Nota + Preview + Multi-Download) --}}
    <x-ui.modal
        wire:model="showGenerateModal"
        :title="$generatedDocument ? 'Detail Dokumen Transaksi' : 'Generate Dokumen Transaksi'"
        :subtitle="$generateBranchLabel"
        :maxWidth="$showGeneratePreview ? '3xl' : 'lg'"
    >
        <form wire:submit="generateDocument" class="space-y-4">
            <div class="rounded-lg border border-slate-200/80 bg-slate-50/70 p-3.5 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500">Cabang Template Otomatis:</span>
                    <x-ui.badge variant="{{ $generateBranchType === 'perorangan' ? 'primary' : 'info' }}" dot>
                        {{ $generateBranchLabel }}
                    </x-ui.badge>
                </div>
                <p class="mt-1.5 text-slate-600">
                    Penyedia: <span class="font-semibold text-slate-900">{{ $generatePenyediaName }}</span>
                </p>
            </div>

            <div class="grid grid-cols-1 gap-3 {{ $generateBranchType === 'perorangan' ? '' : 'sm:grid-cols-2' }}">
                <x-ui.input
                    wire:model="generateDocNumber"
                    name="generateDocNumber"
                    :label="$generateBranchType === 'perorangan' ? 'No. Tanda Terima Honor (Default = No. Bukti)' : 'No. Nota (Default = No. Bukti)'"
                    hint="Terisi otomatis dari nomor bukti dan dapat diubah."
                />

                @if ($generateBranchType !== 'perorangan')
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

            @if ($generateBranchType !== 'perorangan')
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
                            href="{{ route('transaksi.documents.download', [$generateTxId, $generatedDocument, 'variant' => 'bkp']) }}"
                            variant="secondary"
                            size="xs"
                            icon="file-text"
                        >
                            BKP Saja
                        </x-ui.button>
                        <x-ui.button
                            href="{{ route('transaksi.documents.download', [$generateTxId, $generatedDocument, 'variant' => 'nota']) }}"
                            variant="secondary"
                            size="xs"
                            icon="receipt"
                        >
                            {{ $generateBranchType === 'perorangan' ? 'Honor Saja' : 'Nota Saja' }}
                        </x-ui.button>
                        @if (in_array('bast', $generatedVariants, true))
                            <x-ui.button
                                href="{{ route('transaksi.documents.download', [$generateTxId, $generatedDocument, 'variant' => 'bast']) }}"
                                variant="secondary"
                                size="xs"
                                icon="file-check"
                            >
                                BAST
                            </x-ui.button>
                        @endif
                        @if (in_array('surat_pesanan', $generatedVariants, true))
                            <x-ui.button
                                href="{{ route('transaksi.documents.download', [$generateTxId, $generatedDocument, 'variant' => 'surat_pesanan']) }}"
                                variant="secondary"
                                size="xs"
                                icon="shopping-bag"
                            >
                                Surat Pesanan
                            </x-ui.button>
                        @endif
                        @if (in_array('surat_penawaran', $generatedVariants, true))
                            <x-ui.button
                                href="{{ route('transaksi.documents.download', [$generateTxId, $generatedDocument, 'variant' => 'surat_penawaran']) }}"
                                variant="secondary"
                                size="xs"
                                icon="file-spreadsheet"
                            >
                                Surat Penawaran
                            </x-ui.button>
                        @endif
                        <x-ui.button
                            href="{{ route('transaksi.documents.download', [$generateTxId, $generatedDocument, 'variant' => 'zip']) }}"
                            variant="secondary"
                            size="xs"
                            icon="archive"
                        >
                            ZIP (PDF + Foto)
                        </x-ui.button>
                        @if ($hasDocxTemplates)
                            <x-ui.button
                                href="{{ route('transaksi.documents.download-docx', $generateTxId) }}"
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
                            href="{{ route('transaksi.documents.download', [$generateTxId, $generatedDocument]) }}"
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

    {{-- FR-11: Modal Generate Semua + Pop-up Pilihan Format Unduhan --}}
    <x-ui.modal
        wire:model="showBatchModal"
        :title="$batchStage === 'done' ? 'Unduh Hasil Generate Dokumen' : 'Generate Semua Dokumen'"
        maxWidth="lg"
    >
        @if ($batchStage === 'confirm')
            <div class="space-y-4">
                <div class="rounded-lg border border-indigo-100 bg-indigo-50/70 p-4 text-xs text-indigo-950 space-y-1.5">
                    @if ($batchFromSelection)
                        <p class="font-semibold">
                            Generate dokumen untuk {{ $batchTotalCount }} transaksi yang dipilih?
                        </p>
                    @else
                        <p class="font-semibold">
                            Generate untuk seluruh {{ $batchTotalCount }} transaksi hasil filter saat ini?
                        </p>
                    @endif
                    <p class="text-indigo-800">
                        Belum digenerate: <strong>{{ max(0, $batchTotalCount - $batchAlreadyGeneratedCount) }}</strong> •
                        Sudah pernah digenerate: <strong>{{ $batchAlreadyGeneratedCount }}</strong>
                    </p>
                </div>

                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 bg-white p-3 text-xs text-slate-700 cursor-pointer">
                    <input
                        type="checkbox"
                        wire:model="batchRegenerateExisting"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                    >
                    <span>
                        <strong class="block text-slate-900">Regenerate ulang yang sudah ada</strong>
                        Secara default transaksi yang sudah memiliki dokumen akan dilewati. Centang jika ingin membuat versi baru untuk semuanya.
                    </span>
                </label>

                <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                    <x-ui.button variant="secondary" x-on:click="open = false">Batal</x-ui.button>
                    <x-ui.button variant="primary" icon="files" wire:click="startBatchGenerate">
                        Mulai Generate Semua
                    </x-ui.button>
                </div>
            </div>
        @elseif ($batchStage === 'running')
            @php
                $pct = $batchTotalCount > 0 ? min(100, (int) round(($batchProcessedCount / $batchTotalCount) * 100)) : 0;
            @endphp
            <div wire:poll.200ms="processBatchChunk" class="space-y-4 py-2">
                <div class="flex items-center justify-between text-xs font-semibold text-slate-800">
                    <span>Membuat dokumen {{ $batchProcessedCount }} dari {{ $batchTotalCount }}...</span>
                    <span class="tabular-nums text-indigo-700">{{ $pct }}%</span>
                </div>

                <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full rounded-full bg-indigo-600 transition-all duration-200" style="width: {{ $pct }}%"></div>
                </div>

                <p class="text-[11px] text-slate-500">
                    Mohon tunggu, sistem sedang menyusun BKP, Nota/Honor, foto, dan lampiran kustom secara berurutan.
                </p>
            </div>
        @elseif ($batchStage === 'done')
            <div class="space-y-4">
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3.5 text-xs text-emerald-900">
                    <p class="font-semibold">Proses Generate Semua selesai.</p>
                    <p class="mt-0.5 text-emerald-800">
                        Berhasil dibuat: <strong>{{ $batchGeneratedCount }}</strong> •
                        Dilewati (sudah ada): <strong>{{ $batchSkippedCount }}</strong>
                        @if ($batchFailedCount > 0)
                            • Gagal: <strong class="text-rose-700">{{ $batchFailedCount }}</strong>
                        @endif
                    </p>
                </div>

                @if ($batchDownloadToken)
                    <div class="space-y-2.5">
                        <p class="text-xs font-semibold text-slate-800">Pilih Format Unduhan</p>

                        <a
                            href="{{ route('transaksi.batch.download', [$batchDownloadToken, 'format' => 'merged_pdf']) }}"
                            class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3.5 text-left transition-colors hover:border-indigo-300 hover:bg-indigo-50/40"
                        >
                            <div>
                                <p class="text-xs font-semibold text-slate-900">Satu PDF gabungan</p>
                                <p class="mt-0.5 text-[11px] text-slate-500">
                                    Seluruh BKP, Nota/Honor, foto, dan lampiran dari {{ $batchTotalCount }} transaksi digabung berurutan sesuai no. bukti.
                                </p>
                            </div>
                            <x-ui.icon name="file-text" class="h-5 w-5 shrink-0 text-indigo-600" />
                        </a>

                        <a
                            href="{{ route('transaksi.batch.download', [$batchDownloadToken, 'format' => 'zip_per_tx']) }}"
                            class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3.5 text-left transition-colors hover:border-indigo-300 hover:bg-indigo-50/40"
                        >
                            <div>
                                <p class="text-xs font-semibold text-slate-900">ZIP per transaksi</p>
                                <p class="mt-0.5 text-[11px] text-slate-500">
                                    Satu arsip ZIP berisi 1 PDF gabungan per No. Bukti (BPU).
                                </p>
                            </div>
                            <x-ui.icon name="folder-archive" class="h-5 w-5 shrink-0 text-emerald-600" />
                        </a>

                        <a
                            href="{{ route('transaksi.batch.download', [$batchDownloadToken, 'format' => 'zip_per_type']) }}"
                            class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3.5 text-left transition-colors hover:border-indigo-300 hover:bg-indigo-50/40"
                        >
                            <div>
                                <p class="text-xs font-semibold text-slate-900">ZIP per jenis dokumen</p>
                                <p class="mt-0.5 text-[11px] text-slate-500">
                                    Folder terpisah: <code>BKP/</code>, <code>Nota-Honor/</code>{{ $batchHasCustomAttachments ? ', dan Lampiran/' : '' }}.
                                </p>
                            </div>
                            <x-ui.icon name="archive" class="h-5 w-5 shrink-0 text-amber-600" />
                        </a>
                    </div>
                @endif

                <div class="flex justify-end border-t border-slate-100 pt-3">
                    <x-ui.button variant="secondary" x-on:click="open = false">Tutup</x-ui.button>
                </div>
            </div>
        @endif
    </x-ui.modal>

    {{-- Modal Tambah Transaksi Manual (khusus Lembaga Non-ARKAS) --}}
    @if ($isManualMode)
    <x-ui.modal
        wire:model="showCreateManualModal"
        title="Tambah Transaksi Manual (Non-ARKAS)"
        subtitle="Otomatis masuk ke daftar BKP/Nota dan sinkron ke Buku Kas."
        maxWidth="3xl"
    >
        <form wire:submit="saveManualTransaction" class="space-y-4">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <x-ui.input wire:model="manualTxDate" name="manualTxDate" type="date" label="Tanggal Transaksi" required />
                <x-ui.input wire:model="manualReceiptNumber" name="manualReceiptNumber" label="No. Bukti" placeholder="BPU01 / BNU01" />
                <x-ui.select
                    wire:model="manualBudgetId"
                    name="manualBudgetId"
                    label="Sumber Dana"
                    placeholder="Otomatis / Default"
                    :options="$budgetOptions"
                />
                <x-ui.select
                    wire:model="manualPaymentMethod"
                    name="manualPaymentMethod"
                    label="Metode Pembayaran"
                    :options="['tunai' => 'Kas Tunai (BPU)', 'non_tunai' => 'Transfer Bank / Non-Tunai (BNU)']"
                />
                <x-ui.select
                    wire:model="manualBelanjaType"
                    name="manualBelanjaType"
                    label="Klasifikasi Belanja (SPTJM)"
                    :options="['operasi' => 'Belanja Operasi', 'modal' => 'Belanja Modal / Konstruksi / Aset']"
                />
                <x-ui.select
                    wire:model="manualPenyediaId"
                    name="manualPenyediaId"
                    label="Penyedia / Penerima (Opsional)"
                    placeholder="Pilih penyedia nanti/sekarang"
                    :options="$penyediaFilterOptions"
                />
            </div>

            <x-ui.input
                wire:model="manualDescription"
                name="manualDescription"
                label="Uraian Transaksi"
                placeholder="Contoh: Pembelian Bahan Bangunan / Pembayaran Upah Tukang"
                required
            />

            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2.5">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-slate-800">Rincian Item Barang / Jasa</p>
                    <button
                        type="button"
                        wire:click="addManualItemRow"
                        class="inline-flex items-center gap-1 rounded-md bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                    >
                        + Baris Item
                    </button>
                </div>

                @foreach ($manualItems as $idx => $mItem)
                    <div class="grid grid-cols-12 items-end gap-2 rounded-lg border border-slate-200 bg-white p-2.5" wire:key="manual-item-{{ $idx }}">
                        <div class="col-span-12 sm:col-span-5">
                            <x-ui.input wire:model="manualItems.{{ $idx }}.item_name" label="Nama Barang / Jasa" required />
                        </div>
                        <div class="col-span-4 sm:col-span-2">
                            <x-ui.input wire:model="manualItems.{{ $idx }}.quantity" type="number" step="0.001" label="Qty" required />
                        </div>
                        <div class="col-span-4 sm:col-span-2">
                            <x-ui.input wire:model="manualItems.{{ $idx }}.unit" label="Satuan" />
                        </div>
                        <div class="col-span-4 sm:col-span-2">
                            <x-ui.input wire:model="manualItems.{{ $idx }}.unit_price" type="number" step="1" label="Harga (Rp)" required />
                        </div>
                        <div class="col-span-12 flex justify-end sm:col-span-1">
                            @if (count($manualItems) > 1)
                                <button
                                    type="button"
                                    wire:click="removeManualItemRow({{ $idx }})"
                                    class="rounded-md p-2 text-rose-600 hover:bg-rose-50"
                                    title="Hapus baris"
                                >
                                    <x-ui.icon name="trash-2" class="h-4 w-4" />
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                <x-ui.button variant="secondary" x-on:click="open = false">Batal</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="save">Simpan Transaksi</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
    @endif
</div>
