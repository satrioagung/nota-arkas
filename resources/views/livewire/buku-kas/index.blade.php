<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-bold tracking-tight text-slate-900">Buku Kas ARKAS</h1>
            <p class="mt-0.5 text-sm text-slate-500">
                Cetak dan unduh 6 berkas utama ARKAS sesuai format resmi dengan opsi TTD &amp; Cap Sekolah otomatis.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ $singlePrintUrl }}"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50"
            >
                <x-ui.icon name="printer" class="h-4 w-4 text-slate-500" />
                Buka / Cetak PDF
            </a>
            <a
                href="{{ $singlePdfUrl }}"
                class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-indigo-700"
            >
                <x-ui.icon name="download" class="h-4 w-4" />
                Unduh {{ $documentTypes[$selectedDoc]['short'] ?? 'PDF' }}
            </a>
            <a
                href="{{ $bundlePdfUrl }}"
                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-emerald-700"
            >
                <x-ui.icon name="files" class="h-4 w-4" />
                Gabung Paket PDF ({{ count($bundleDocs) }})
            </a>
            <a
                href="{{ $bundleZipUrl }}"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-slate-800 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-slate-900"
            >
                <x-ui.icon name="archive" class="h-4 w-4" />
                Unduh ZIP
            </a>
        </div>
    </div>

    @if ($syncMessage)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ $syncMessage }}
        </div>
    @endif

    @if ($syncError)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            {{ $syncError }}
        </div>
    @endif

    {{-- Banner Sinkronisasi Cepat arkas.db (hanya mode ARKAS) atau Panel Input Kas Manual (mode Non-ARKAS) --}}
    @if ($isManualMode)
        <div class="rounded-xl border border-indigo-200 bg-indigo-50/50 p-4 space-y-4">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-indigo-950">Mode Non-ARKAS: Kelola Sumber Dana &amp; Mutasi Kas Manual</h2>
                    <p class="mt-0.5 text-xs text-indigo-800">
                        Belanja otomatis masuk dari menu Transaksi / Impor Excel. Gunakan panel ini untuk mencatat Terima Dana (Termin/Tahap), Tarik Tunai, Saldo Awal, Pajak, dan Status Tutup Bulan.
                    </p>
                </div>
                <button
                    type="button"
                    wire:click="toggleManualPanel"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-700"
                >
                    <x-ui.icon :name="$showManualPanel ? 'chevron-up' : 'plus-circle'" class="h-4 w-4" />
                    {{ $showManualPanel ? 'Tutup Panel Input Kas' : 'Input Mutasi / Sumber Dana' }}
                </button>
            </div>

            @if ($showManualPanel)
                <div class="grid grid-cols-1 gap-4 border-t border-indigo-200/70 pt-4 lg:grid-cols-12">
                    <form wire:submit="saveCashMutation" class="space-y-3 rounded-xl border border-slate-200 bg-white p-4 lg:col-span-7">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Catat Mutasi Kas Non-Belanja</h3>
                        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700">Jenis Mutasi</label>
                                <select wire:model.live="cashMutationType" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                    <option value="terima_dana">Terima Dana Bantuan / Termin (Masuk Bank)</option>
                                    <option value="tarik_tunai">Tarik Tunai dari Bank (Bank → Tunai)</option>
                                    <option value="setor_tunai">Setor Tunai ke Bank (Tunai → Bank)</option>
                                    <option value="saldo_awal_bank">Saldo Awal Bank</option>
                                    <option value="saldo_awal_tunai">Saldo Awal Kas Tunai</option>
                                    <option value="pajak_terima">Pungut / Terima Pajak Belanja</option>
                                    <option value="pajak_setor">Setor Pajak ke Negara</option>
                                    <option value="bunga_bank">Bunga Bank / Jasa Giro</option>
                                    <option value="pajak_bunga">Pajak Bunga / Admin Bank</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700">Sumber Dana</label>
                                <select wire:model="cashMutationBudgetId" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                    <option value="">Otomatis / Default</option>
                                    @foreach ($manualBudgets as $mb)
                                        <option value="{{ $mb->id }}">{{ $mb->tahun_anggaran }} — {{ $mb->sumber_dana_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700">Tanggal</label>
                                <input type="date" wire:model="cashMutationDate" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs" required />
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700">No. Bukti (Opsional)</label>
                                <input type="text" wire:model="cashMutationNoBukti" placeholder="BBU01 / SSP" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-[11px] font-semibold text-slate-700">Uraian Mutasi</label>
                                <input type="text" wire:model="cashMutationUraian" placeholder="Contoh: Pencairan DAK Tahap I / Tarik Tunai" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs" required />
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700">Nominal (Rp)</label>
                                <input type="number" step="1" wire:model="cashMutationAmount" placeholder="0" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs" required />
                            </div>
                            @if (in_array($cashMutationType, ['pajak_terima', 'pajak_setor'], true))
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700">Jenis Pajak</label>
                                    <select wire:model="cashTaxType" class="mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                        <option value="ppn">PPN</option>
                                        <option value="pph_21">PPh 21</option>
                                        <option value="pph_22">PPh 22</option>
                                        <option value="pph_23">PPh 23</option>
                                        <option value="pph_4">PPh Pasal 4(2)</option>
                                        <option value="sspd">SSPD / Pajak Daerah</option>
                                    </select>
                                </div>
                            @endif
                        </div>
                        <div class="flex justify-end pt-1">
                            <button type="submit" class="rounded-lg bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
                                Simpan Mutasi Kas
                            </button>
                        </div>
                    </form>

                    <div class="space-y-4 lg:col-span-5">
                        <form wire:submit="saveManualBudget" class="space-y-2.5 rounded-xl border border-slate-200 bg-white p-4">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Tambah / Update Sumber Dana</h3>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <div class="sm:col-span-3">
                                    <input type="text" wire:model="newBudgetName" placeholder="Nama Program / Sumber Dana (mis. DAK Fisik)" class="block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs" required />
                                </div>
                                <input type="number" wire:model="newBudgetYear" placeholder="Tahun" class="block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs" required />
                                <input type="number" step="1" wire:model="newBudgetPagu" placeholder="Nominal Pagu (Rp)" class="block w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs sm:col-span-2" required />
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" class="rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-900">
                                    Simpan Pagu
                                </button>
                            </div>
                        </form>

                        @if ($manualBudgets->isNotEmpty() && $periodType === 'bulanan')
                            @php
                                $primaryManualBudget = $manualBudgets->firstWhere('tahun_anggaran', $tahunAnggaran) ?? $manualBudgets->first();
                                $monthClosedState = (bool) ($primaryManualBudget->aktivasi_periods[$periodValue]['is_closed'] ?? false);
                            @endphp
                            <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-white p-3.5 text-xs">
                                <div>
                                    <p class="font-semibold text-slate-800">Status {{ $monthNames[$periodValue] ?? '' }} {{ $tahunAnggaran }}</p>
                                    <p class="text-[11px] text-slate-500">
                                        {{ $monthClosedState ? 'Final (Tanpa Watermark Draft)' : 'Terbuka (Watermark Draft otomatis)' }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    wire:click="toggleManualMonthClose({{ $primaryManualBudget->id }}, {{ $periodValue }})"
                                    @class([
                                        'rounded-lg px-3 py-1.5 text-xs font-semibold text-white',
                                        'bg-amber-600 hover:bg-amber-700' => $monthClosedState,
                                        'bg-indigo-600 hover:bg-indigo-700' => ! $monthClosedState,
                                    ])
                                >
                                    {{ $monthClosedState ? 'Buka Kembali (Draft)' : 'Tandai Final (Selesai)' }}
                                </button>
                            </div>
                        @endif
                    </div>
                </div>

                @if ($manualCashMutations->isNotEmpty())
                    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                        <table class="min-w-full divide-y divide-slate-100 text-xs">
                            <thead class="bg-slate-50 text-slate-600">
                                <tr>
                                    <th class="px-3 py-2 text-left font-semibold">Tanggal</th>
                                    <th class="px-3 py-2 text-left font-semibold">Kode</th>
                                    <th class="px-3 py-2 text-left font-semibold">No. Bukti</th>
                                    <th class="px-3 py-2 text-left font-semibold">Uraian</th>
                                    <th class="px-3 py-2 text-right font-semibold">Nominal</th>
                                    <th class="px-3 py-2 text-right font-semibold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($manualCashMutations as $mc)
                                    <tr>
                                        <td class="px-3 py-1.5 whitespace-nowrap">{{ $mc->tanggal_transaksi?->format('d-m-Y') }}</td>
                                        <td class="px-3 py-1.5 whitespace-nowrap font-mono">{{ $mc->kode_bku }}</td>
                                        <td class="px-3 py-1.5 whitespace-nowrap">{{ $mc->no_bukti ?: '-' }}</td>
                                        <td class="px-3 py-1.5">{{ $mc->uraian }}</td>
                                        <td class="px-3 py-1.5 text-right font-semibold tabular-nums">Rp {{ number_format((float) $mc->saldo, 0, ',', '.') }}</td>
                                        <td class="px-3 py-1.5 text-right">
                                            <button
                                                type="button"
                                                wire:click="deleteCashMutation({{ $mc->id }})"
                                                wire:confirm="Hapus entri mutasi kas ini?"
                                                class="text-xs font-semibold text-rose-600 hover:underline"
                                            >
                                                Hapus
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
        </div>
    @elseif (! $filters['has_data'])
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-amber-900">Data Buku Kas ARKAS Belum Tersedia di Lembaga Ini</h2>
                    <p class="mt-0.5 text-xs text-amber-800">
                        Unggah file <code class="rounded bg-amber-100 px-1 py-0.5">arkas.db</code> di sini (atau lakukan sinkronisasi di menu Lembaga → Data ARKAS) untuk mengisi saldo kas, mutasi bank/tunai, pajak, SPTJM, dan RPD K7.
                    </p>
                </div>
                <form wire:submit="syncLedgerFromUpload" class="flex flex-wrap items-center gap-2">
                    <input
                        type="file"
                        wire:model="quickArkasFile"
                        class="block text-xs text-slate-600 file:mr-2 file:rounded-lg file:border-0 file:bg-amber-700 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-amber-800"
                    />
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-amber-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-amber-800 disabled:opacity-60"
                    >
                        <x-ui.icon name="refresh-cw" class="h-3.5 w-3.5" />
                        Muat Buku Kas
                    </button>
                </form>
            </div>
        </div>
    @endif

    {{-- Pemilih 6 Dokumen Utama ARKAS --}}
    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-6">
        @foreach ($documentTypes as $docKey => $docInfo)
            @php
                $isActive = $selectedDoc === $docKey;
            @endphp
            <div
                @class([
                    'relative flex flex-col justify-between rounded-xl border p-3 transition cursor-pointer',
                    'border-indigo-500 bg-indigo-50/70 ring-1 ring-indigo-500' => $isActive,
                    'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/50' => ! $isActive,
                ])
                wire:click="selectDocument('{{ $docKey }}')"
            >
                <div class="flex items-start justify-between gap-2">
                    <span @class([
                        'inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-bold',
                        'bg-indigo-600 text-white' => $isActive,
                        'bg-slate-100 text-slate-700' => ! $isActive,
                    ])>
                        {{ $docInfo['short'] }}
                    </span>

                    <label class="inline-flex items-center gap-1 text-[11px] text-slate-500" title="Sertakan dalam Unduh Paket" onclick="event.stopPropagation()">
                        <input
                            type="checkbox"
                            wire:model.live="bundleDocs"
                            value="{{ $docKey }}"
                            class="h-3.5 w-3.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                        />
                        <span>Paket</span>
                    </label>
                </div>

                <div class="mt-2">
                    <p class="text-xs font-semibold leading-snug text-slate-900">{{ $docInfo['label'] }}</p>
                    <p class="mt-0.5 text-[11px] text-slate-500">
                        {{ $docInfo['orientation'] === 'L' ? 'Landscape' : 'Portrait' }}
                    </p>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Panel Filter & Pengaturan TTD + Cap --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
        {{-- Filter Periode & Kertas --}}
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs lg:col-span-8">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700">Tahun Anggaran</label>
                    <select
                        wire:model.live="tahunAnggaran"
                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        @forelse ($filters['years'] as $yearOpt)
                            <option value="{{ $yearOpt }}">Tahun {{ $yearOpt }}</option>
                        @empty
                            <option value="{{ $tahunAnggaran }}">Tahun {{ $tahunAnggaran }}</option>
                        @endforelse
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700">Sumber Dana</label>
                    <select
                        wire:model.live="sumberDanaId"
                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">Semua Sumber Dana</option>
                        @foreach ($filters['sumber_dana_by_year'][$tahunAnggaran] ?? [] as $sd)
                            <option value="{{ $sd['id'] }}">{{ $sd['nama'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700">Jenis Periode</label>
                    <select
                        wire:model.live="periodType"
                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="bulanan">Bulanan</option>
                        <option value="tahap">Per Tahap (I / II)</option>
                        <option value="semester">Per Semester (I / II)</option>
                        <option value="tahunan">Tahunan (Jan - Des)</option>
                    </select>
                </div>

                @if ($periodType === 'bulanan')
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Bulan</label>
                        <select
                            wire:model.live="periodValue"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            @php
                                $monthStates = $filters['months_status_by_year'][$tahunAnggaran] ?? [];
                            @endphp
                            @foreach ($monthNames as $mNum => $mName)
                                @php
                                    $state = $monthStates[$mNum] ?? null;
                                    $badge = $state ? ($state['entry_count'] > 0 ? ($state['is_closed'] ? '✓ Selesai' : 'Draft') : 'Kosong') : '';
                                @endphp
                                <option value="{{ $mNum }}">
                                    {{ $mName }}{{ $badge !== '' ? " ({$badge})" : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($periodType === 'tahap' || $periodType === 'semester')
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">{{ $periodType === 'tahap' ? 'Pilih Tahap' : 'Pilih Semester' }}</label>
                        <select
                            wire:model.live="periodValue"
                            class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option value="1">{{ $periodType === 'tahap' ? 'Tahap I (Jan - Jun)' : 'Semester I (Jan - Jun)' }}</option>
                            <option value="2">{{ $periodType === 'tahap' ? 'Tahap II (Jul - Des)' : 'Semester II (Jul - Des)' }}</option>
                        </select>
                    </div>
                @endif

                <div>
                    <label class="block text-xs font-semibold text-slate-700">Ukuran Kertas</label>
                    <select
                        wire:model.live="paperSize"
                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="A4">A4 (210 × 297 mm)</option>
                        <option value="F4">F4 / Folio (215 × 330 mm)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700">Watermark Draft</label>
                    <select
                        wire:model.live="draftMode"
                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="auto">Otomatis sesuai BKU ARKAS</option>
                        <option value="never">Tanpa Watermark Draft</option>
                        <option value="always">Tampilkan Watermark Draft</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700">Tanggal TTD (Opsional)</label>
                    <input
                        type="date"
                        wire:model.live="tanggalCetak"
                        class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-indigo-500 focus:ring-indigo-500"
                    />
                </div>
            </div>
        </div>

        {{-- Pengaturan TTD & Cap Sekolah --}}
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs lg:col-span-4">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600">Tanda Tangan &amp; Cap</h2>
                <a href="{{ route('pengaturan.index') }}" class="text-[11px] font-medium text-indigo-600 hover:text-indigo-700">
                    Kelola Aset TTD/Cap &rarr;
                </a>
            </div>

            <div class="mt-3 space-y-2.5 text-xs">
                <label class="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                    <span class="flex items-center gap-2 font-medium text-slate-800">
                        <input type="checkbox" wire:model.live="showTtdKepsek" class="h-4 w-4 rounded border-slate-300 text-indigo-600" />
                        TTD {{ $leaderTitle }}
                    </span>
                    <span @class(['text-[11px] font-medium', 'text-emerald-600' => $hasKepsekSig, 'text-amber-600' => ! $hasKepsekSig])>
                        {{ $hasKepsekSig ? 'Tersedia' : 'Belum diunggah' }}
                    </span>
                </label>

                <label class="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                    <span class="flex items-center gap-2 font-medium text-slate-800">
                        <input type="checkbox" wire:model.live="showCapKepsek" class="h-4 w-4 rounded border-slate-300 text-indigo-600" />
                        Cap (Hanya {{ $leaderTitle }})
                    </span>
                    <span @class(['text-[11px] font-medium', 'text-emerald-600' => $hasStamp, 'text-amber-600' => ! $hasStamp])>
                        {{ $hasStamp ? 'Tersedia' : 'Belum diunggah' }}
                    </span>
                </label>

                <label class="flex items-center justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                    <span class="flex items-center gap-2 font-medium text-slate-800">
                        <input type="checkbox" wire:model.live="showTtdBendahara" class="h-4 w-4 rounded border-slate-300 text-indigo-600" />
                        TTD Bendahara
                    </span>
                    <span @class(['text-[11px] font-medium', 'text-emerald-600' => $hasBendaharaSig, 'text-amber-600' => ! $hasBendaharaSig])>
                        {{ $hasBendaharaSig ? 'Tersedia' : 'Belum diunggah' }}
                    </span>
                </label>

                <p class="text-[11px] text-slate-500">
                    Catatan: Stempel / Cap hanya dibubuhkan di area tanda tangan <strong>{{ $leaderTitle }}</strong>.
                </p>

                @if (! $isManualMode && $filters['has_data'])
                    <form wire:submit="syncLedgerFromUpload" class="mt-2 flex items-center gap-2 border-t border-slate-100 pt-2.5">
                        <input
                            type="file"
                            wire:model="quickArkasFile"
                            class="block w-full text-[11px] text-slate-500 file:mr-2 file:rounded file:border-0 file:bg-slate-200 file:px-2 file:py-1 file:text-[11px] file:font-semibold file:text-slate-700 hover:file:bg-slate-300"
                        />
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="shrink-0 rounded-md bg-slate-700 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-slate-800 disabled:opacity-60"
                        >
                            Perbarui DB
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    {{-- Live Preview Berkas ARKAS --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-2.5">
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-700">
                <x-ui.icon name="eye" class="h-4 w-4 text-indigo-600" />
                Pratinjau Dokumen: {{ $documentTypes[$selectedDoc]['label'] ?? '' }}
            </div>
            <span class="text-[11px] text-slate-400">
                Orientasi: {{ ($documentTypes[$selectedDoc]['orientation'] ?? 'L') === 'L' ? 'Landscape' : 'Portrait' }} • {{ $paperSize }}
            </span>
        </div>

        <iframe
            title="Pratinjau {{ $documentTypes[$selectedDoc]['label'] ?? 'Buku Kas' }}"
            srcdoc="{{ $previewHtml }}"
            class="h-[780px] w-full border-0 bg-slate-200"
        ></iframe>
    </div>
</div>
