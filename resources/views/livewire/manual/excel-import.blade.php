<div class="space-y-6">
    @if ($lastImportSummary)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-900">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-semibold">Impor Excel Berhasil</p>
                    <p class="mt-0.5">
                        File <strong>{{ $lastImportSummary['filename'] }}</strong> ke <strong>{{ $lastImportSummary['institution_name'] }}</strong>:
                        <strong>{{ $lastImportSummary['imported_records'] }}</strong> transaksi baru diimpor,
                        <strong>{{ $lastImportSummary['skipped_records'] }}</strong> dilewati (duplikat).
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.button href="{{ route('transaksi.index') }}" variant="primary" size="xs" icon="receipt-text">
                        Lihat Transaksi
                    </x-ui.button>
                    <x-ui.button href="{{ route('buku-kas.index') }}" variant="secondary" size="xs" icon="book-open-text">
                        Buku Kas
                    </x-ui.button>
                </div>
            </div>
        </div>
    @endif

    @if ($errorMessage)
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
            <p class="font-semibold">Pembacaan File Excel Gagal</p>
            <p class="mt-0.5">{{ $errorMessage }}</p>
        </div>
    @endif

    <x-ui.card
        title="Impor Data Transaksi dari Excel (.xlsx)"
        subtitle="Pengganti upload arkas.db untuk lembaga Non-ARKAS (DAK, Revitalisasi, Yayasan, atau dana non-BOS lainnya)."
    >
        <x-slot:actions>
            <a
                href="{{ route('manual.excel.template') }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
            >
                <x-ui.icon name="file-spreadsheet" class="h-4 w-4" />
                Download Template Excel (.xlsx)
            </a>
        </x-slot:actions>

        <div class="space-y-4">
            <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/70 p-5 text-center">
                <p class="text-xs font-medium text-slate-700">
                    Unduh template Excel di kanan atas, isi baris belanja (baris dengan <code class="rounded bg-white px-1 py-0.5">tanggal + no_bukti</code> sama otomatis digabung menjadi 1 nota multi-item), lalu unggah di sini.
                </p>

                <div class="mt-3 flex justify-center">
                    <input
                        type="file"
                        wire:model="excelFile"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        class="block text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-600 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-indigo-700"
                    />
                </div>
                <div wire:loading wire:target="excelFile" class="mt-2 text-xs font-medium text-indigo-600">
                    Membaca dan memvalidasi file Excel...
                </div>
            </div>

            @if ($preview)
                <div class="space-y-4 rounded-xl border border-indigo-200 bg-indigo-50/40 p-4">
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-lg bg-white p-3 shadow-xs">
                            <p class="text-[11px] text-slate-500">Transaksi Baru</p>
                            <p class="mt-0.5 text-lg font-bold text-indigo-700">{{ $preview['new_count'] }}</p>
                        </div>
                        <div class="rounded-lg bg-white p-3 shadow-xs">
                            <p class="text-[11px] text-slate-500">Duplikat (Dilewati)</p>
                            <p class="mt-0.5 text-lg font-bold text-amber-600">{{ $preview['duplicate_count'] }}</p>
                        </div>
                        <div class="rounded-lg bg-white p-3 shadow-xs">
                            <p class="text-[11px] text-slate-500">Baris Error</p>
                            <p class="mt-0.5 text-lg font-bold text-rose-600">{{ count($preview['errors']) }}</p>
                        </div>
                        <div class="rounded-lg bg-white p-3 shadow-xs">
                            <p class="text-[11px] text-slate-500">Total Nominal</p>
                            <p class="mt-0.5 text-sm font-bold text-emerald-700">{{ \App\Support\Format::rupiah($preview['total_amount']) }}</p>
                        </div>
                    </div>

                    @if (! empty($preview['errors']))
                        <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                            <p class="font-semibold">Baris Dilewati Karena Format Tidak Valid:</p>
                            <ul class="mt-1 list-disc pl-4 space-y-0.5">
                                @foreach (array_slice($preview['errors'], 0, 8) as $err)
                                    <li>{{ $err }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if (! empty($preview['sample_rows']))
                        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                            <table class="min-w-full divide-y divide-slate-100 text-xs">
                                <thead class="bg-slate-50 text-slate-600">
                                    <tr>
                                        <th class="px-3 py-2 text-left font-semibold">Tanggal</th>
                                        <th class="px-3 py-2 text-left font-semibold">No. Bukti</th>
                                        <th class="px-3 py-2 text-left font-semibold">Uraian &amp; Penyedia</th>
                                        <th class="px-3 py-2 text-left font-semibold">Sumber Dana / Jenis</th>
                                        <th class="px-3 py-2 text-right font-semibold">Item</th>
                                        <th class="px-3 py-2 text-right font-semibold">Nominal</th>
                                        <th class="px-3 py-2 text-center font-semibold">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($preview['sample_rows'] as $row)
                                        <tr>
                                            <td class="px-3 py-2 whitespace-nowrap">{{ $row['transaction_date'] }}</td>
                                            <td class="px-3 py-2 whitespace-nowrap font-semibold">{{ $row['receipt_number'] ?: '-' }}</td>
                                            <td class="px-3 py-2">
                                                <p class="font-medium text-slate-800">{{ $row['description'] }}</p>
                                                <p class="text-[11px] text-slate-500">{{ $row['penyedia_name'] ?: '-' }} ({{ $row['tipe_penyedia'] }})</p>
                                            </td>
                                            <td class="px-3 py-2 text-[11px] text-slate-600">
                                                {{ $row['sumber_dana'] }} • {{ ucfirst(str_replace('_', ' ', $row['payment_method'])) }} • {{ ucfirst($row['belanja_type']) }}
                                            </td>
                                            <td class="px-3 py-2 text-right tabular-nums">{{ count($row['items']) }}</td>
                                            <td class="px-3 py-2 text-right font-semibold tabular-nums">{{ \App\Support\Format::rupiah($row['amount']) }}</td>
                                            <td class="px-3 py-2 text-center">
                                                @if ($row['is_duplicate'])
                                                    <x-ui.badge variant="warning">Duplikat</x-ui.badge>
                                                @else
                                                    <x-ui.badge variant="success">Baru</x-ui.badge>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <div class="flex justify-end gap-2">
                        <x-ui.button variant="secondary" wire:click="cancelPreview">Batal</x-ui.button>
                        <x-ui.button
                            variant="primary"
                            icon="upload"
                            wire:click="confirmImport"
                            :disabled="$preview['new_count'] === 0"
                        >
                            Impor {{ $preview['new_count'] }} Transaksi
                        </x-ui.button>
                    </div>
                </div>
            @endif
        </div>
    </x-ui.card>

    <x-ui.card title="Riwayat Impor" :padding="false">
        @if ($batches->isEmpty())
            <div class="p-6">
                <x-ui.empty-state compact icon="history" title="Belum ada riwayat impor" description="Riwayat impor file Excel pada lembaga ini akan tampil di sini." />
            </div>
        @else
            <x-ui.table class="rounded-none border-0">
                <x-slot:head>
                    <x-ui.table.th>File</x-ui.table.th>
                    <x-ui.table.th>Tanggal</x-ui.table.th>
                    <x-ui.table.th align="right">Diimpor</x-ui.table.th>
                    <x-ui.table.th align="right">Dilewati</x-ui.table.th>
                </x-slot:head>
                @foreach ($batches as $batch)
                    <x-ui.table.row>
                        <x-ui.table.td class="font-medium">{{ $batch->original_filename }}</x-ui.table.td>
                        <x-ui.table.td class="text-xs text-slate-600">{{ \App\Support\Format::tanggal($batch->imported_at) }}</x-ui.table.td>
                        <x-ui.table.td align="right" class="font-semibold text-emerald-700">{{ $batch->imported_records }}</x-ui.table.td>
                        <x-ui.table.td align="right" class="text-slate-500">{{ $batch->skipped_records }}</x-ui.table.td>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>
</div>
