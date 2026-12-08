@php
    $fmtRp = static fn (float|int $v): string => 'Rp ' . number_format((float) $v, 0, ',', '.');
@endphp

<div class="space-y-6">
    {{-- Tab Navigation & Global Period Filter --}}
    <div class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-xs lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Tab Transparansi Publik">
            @php
                $tabs = [
                    'ringkasan' => ['label' => 'Ringkasan', 'icon' => 'layout-dashboard'],
                    'bku' => ['label' => 'BKU', 'icon' => 'receipt-text'],
                    'bank' => ['label' => 'Buku Bank', 'icon' => 'landmark'],
                    'tunai' => ['label' => 'Buku Tunai', 'icon' => 'wallet'],
                    'pajak' => ['label' => 'Buku Pajak', 'icon' => 'percent'],
                ];
            @endphp
            @foreach ($tabs as $tabKey => $tabMeta)
                <button
                    type="button"
                    role="tab"
                    aria-selected="{{ $activeTab === $tabKey ? 'true' : 'false' }}"
                    wire:click="setTab('{{ $tabKey }}')"
                    @class([
                        'inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors',
                        'bg-indigo-600 text-white shadow-xs' => $activeTab === $tabKey,
                        'bg-slate-100 text-slate-700 hover:bg-slate-200/80' => $activeTab !== $tabKey,
                    ])
                >
                    <x-ui.icon :name="$tabMeta['icon']" class="h-3.5 w-3.5" />
                    <span>{{ $tabMeta['label'] }}</span>
                </button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <select
                wire:model.live="filterYear"
                aria-label="Filter Tahun Anggaran"
                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-indigo-500 focus:ring-indigo-500"
            >
                <option value="">Semua Tahun</option>
                @foreach ($availableYears as $yr)
                    <option value="{{ $yr }}">Tahun {{ $yr }}</option>
                @endforeach
            </select>

            <select
                wire:model.live="filterMonth"
                aria-label="Filter Bulan"
                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-indigo-500 focus:ring-indigo-500"
            >
                <option value="">Semua Bulan</option>
                @foreach ($monthNames as $mNum => $mName)
                    <option value="{{ $mNum }}">{{ $mName }}</option>
                @endforeach
            </select>

            @if ($filterYear !== '' || $filterMonth !== '' || $search !== '')
                <button
                    type="button"
                    wire:click="resetFilters"
                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-100"
                >
                    <x-ui.icon name="rotate-ccw" class="h-3.5 w-3.5" />
                    Reset
                </button>
            @endif
        </div>
    </div>

    {{-- TAB 1: RINGKASAN --}}
    @if ($activeTab === 'ringkasan')
        <div class="space-y-6">
            {{-- Data Sekolah & Sumber Dana / Pagu --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <x-ui.card class="lg:col-span-5" title="Data Sekolah" subtitle="Identitas satuan pendidikan pengelola dana BOSP.">
                    <dl class="divide-y divide-slate-100 text-xs">
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-slate-500">Nama Sekolah</dt>
                            <dd class="text-right font-semibold text-slate-900">{{ $institution->name }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-slate-500">NPSN</dt>
                            <dd class="text-right font-medium text-slate-800 tabular-nums">{{ $institution->npsn ?: '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-slate-500">Jenjang</dt>
                            <dd class="text-right font-medium text-slate-800">{{ $institution->education_level ?: '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-slate-500">Wilayah / Alamat</dt>
                            <dd class="max-w-xs text-right text-slate-700">
                                @if ($primaryBudget && ($primaryBudget->wilayah_kecamatan || $primaryBudget->wilayah_kabupaten))
                                    {{ collect([$primaryBudget->wilayah_kecamatan, $primaryBudget->wilayah_kabupaten, $primaryBudget->wilayah_provinsi])->filter()->implode(', ') }}
                                @else
                                    {{ $institution->address ?: '-' }}
                                @endif
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-slate-500">{{ $institution->resolvedLeaderTitle() }}</dt>
                            <dd class="text-right font-medium text-slate-800">{{ $primaryBudget?->principal_name ?: $institution->principal_name ?: '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2">
                            <dt class="text-slate-500">Bendahara</dt>
                            <dd class="text-right font-medium text-slate-800">{{ $primaryBudget?->treasurer_name ?: $institution->treasurer_name ?: '-' }}</dd>
                        </div>
                    </dl>
                </x-ui.card>

                <x-ui.card class="lg:col-span-7" title="Sumber Dana &amp; Pagu Anggaran" subtitle="Rincian pagu anggaran ARKAS dan realisasi belanja tercatat.">
                    <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div class="rounded-lg border border-indigo-100 bg-indigo-50/70 p-3.5">
                            <p class="text-[11px] font-medium text-indigo-700">Total Transaksi Belanja</p>
                            <p class="mt-1 text-xl font-bold text-indigo-950 tabular-nums">
                                {{ number_format($totalTransaksi, 0, ',', '.') }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-emerald-100 bg-emerald-50/70 p-3.5">
                            <p class="text-[11px] font-medium text-emerald-700">Total Nilai Belanja</p>
                            <p class="mt-1 text-xl font-bold text-emerald-950 tabular-nums">
                                {{ $fmtRp($totalNominalBelanja) }}
                            </p>
                        </div>
                    </div>

                    @if ($budgets->isEmpty())
                        <x-ui.empty-state
                            compact
                            icon="coins"
                            title="Data pagu belum tersedia"
                            description="Data sumber dana dan pagu anggaran ARKAS belum disinkronkan."
                        />
                    @else
                        <div class="overflow-x-auto rounded-lg border border-slate-200">
                            <table class="min-w-full divide-y divide-slate-100 text-xs">
                                <thead class="bg-slate-50 text-slate-600">
                                    <tr>
                                        <th class="px-3 py-2 text-left font-semibold">Tahun</th>
                                        <th class="px-3 py-2 text-left font-semibold">Sumber Dana</th>
                                        <th class="px-3 py-2 text-right font-semibold">Pagu Anggaran</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    @foreach ($budgets as $b)
                                        <tr>
                                            <td class="px-3 py-2 font-semibold text-slate-900 tabular-nums">{{ $b->tahun_anggaran }}</td>
                                            <td class="px-3 py-2 text-slate-700">
                                                {{ $b->sumber_dana_name ?: 'BOS Reguler' }}
                                                @if ($b->sumber_dana_kode)
                                                    <span class="text-slate-400">({{ $b->sumber_dana_kode }})</span>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2 text-right font-semibold text-slate-900 tabular-nums">
                                                {{ $fmtRp((float) $b->pagu_jumlah) }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-ui.card>
            </div>

            {{-- Charts Row: Grafik Transaksi Bulanan & Nilai Belanja per Bulan --}}
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <x-ui.card
                    title="Grafik Transaksi Bulanan"
                    subtitle="Distribusi jumlah transaksi per bulan ({{ $filterYear !== '' ? 'Tahun '.$filterYear : 'Semua Tahun' }})."
                >
                    @if ($totalTransaksi === 0)
                        <x-ui.empty-state
                            compact
                            icon="bar-chart-3"
                            title="Belum ada data transaksi"
                            description="Grafik jumlah transaksi per bulan akan tampil setelah data tersedia."
                        />
                    @else
                        <div
                            wire:key="pub-chart-count-{{ $chartRenderKey }}"
                            x-data="{
                                chart: null,
                                init() {
                                    if (typeof window.ApexCharts === 'undefined') return;
                                    const options = {
                                        chart: { type: 'bar', height: 280, toolbar: { show: false }, fontFamily: 'inherit' },
                                        series: [{ name: 'Jumlah Transaksi', data: @js($monthlyTxCounts) }],
                                        xaxis: { categories: @js($monthlyLabels) },
                                        colors: ['#4f46e5'],
                                        plotOptions: { bar: { borderRadius: 6, columnWidth: '52%' } },
                                        dataLabels: { enabled: false },
                                        yaxis: { labels: { formatter: (val) => Math.round(val) } },
                                        grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
                                        tooltip: { y: { formatter: (val) => val + ' transaksi' } }
                                    };
                                    this.chart = new window.ApexCharts(this.$refs.canvas, options);
                                    this.chart.render();
                                },
                                destroy() { this.chart?.destroy(); }
                            }"
                        >
                            <div x-ref="canvas" class="min-h-[280px]"></div>
                        </div>
                    @endif
                </x-ui.card>

                <x-ui.card
                    title="Nilai Belanja per Bulan"
                    subtitle="Akumulasi nominal belanja per bulan ({{ $filterYear !== '' ? 'Tahun '.$filterYear : 'Semua Tahun' }})."
                >
                    @if ($totalTransaksi === 0)
                        <x-ui.empty-state
                            compact
                            icon="trending-up"
                            title="Belum ada data transaksi"
                            description="Grafik nilai belanja bulanan akan tampil setelah data transaksi tersedia."
                        />
                    @else
                        <div
                            wire:key="pub-chart-spend-{{ $chartRenderKey }}"
                            x-data="{
                                chart: null,
                                init() {
                                    if (typeof window.ApexCharts === 'undefined') return;
                                    const formatRp = (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v || 0));
                                    const options = {
                                        chart: { type: 'area', height: 280, toolbar: { show: false }, fontFamily: 'inherit' },
                                        series: [{ name: 'Nilai Belanja', data: @js($monthlySpendTotals) }],
                                        xaxis: { categories: @js($monthlyLabels) },
                                        colors: ['#10b981'],
                                        stroke: { curve: 'smooth', width: 2.5 },
                                        fill: {
                                            type: 'gradient',
                                            gradient: { shadeIntensity: 1, opacityFrom: 0.35, opacityTo: 0.05 }
                                        },
                                        dataLabels: { enabled: false },
                                        yaxis: {
                                            labels: {
                                                formatter: (val) => val >= 1000000
                                                    ? 'Rp ' + (val / 1000000).toFixed(1) + ' Jt'
                                                    : formatRp(val)
                                            }
                                        },
                                        grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
                                        tooltip: { y: { formatter: (val) => formatRp(val) } }
                                    };
                                    this.chart = new window.ApexCharts(this.$refs.canvas, options);
                                    this.chart.render();
                                },
                                destroy() { this.chart?.destroy(); }
                            }"
                        >
                            <div x-ref="canvas" class="min-h-[280px]"></div>
                        </div>
                    @endif
                </x-ui.card>
            </div>
        </div>

    {{-- TAB 2: BKU (Daftar Transaksi Lengkap tanpa Status + Tombol Detail Dokumen) --}}
    @elseif ($activeTab === 'bku')
        <x-ui.card
            title="Daftar Transaksi BKU"
            subtitle="Klik Detail untuk melihat bukti dokumen (BKP, Nota, BAST, Surat Pesanan/Penawaran, Lampiran, dan Foto)."
            :padding="false"
        >
            <x-slot:actions>
                <div class="w-full sm:w-64">
                    <x-ui.input
                        wire:model.live.debounce.300ms="search"
                        placeholder="Cari no. bukti / uraian / penyedia..."
                        icon="search"
                    />
                </div>
            </x-slot:actions>

            @if ($bkuTransactions->isEmpty())
                <div class="p-6">
                    <x-ui.empty-state
                        compact
                        icon="receipt-text"
                        title="Tidak ada transaksi ditemukan"
                        description="Belum ada transaksi untuk filter atau kata kunci pencarian saat ini."
                    />
                </div>
            @else
                <x-ui.table class="rounded-none border-0">
                    <x-slot:head>
                        <x-ui.table.th>No. Bukti</x-ui.table.th>
                        <x-ui.table.th>Tanggal</x-ui.table.th>
                        <x-ui.table.th>Uraian &amp; Penyedia</x-ui.table.th>
                        <x-ui.table.th align="right">Nominal</x-ui.table.th>
                        <x-ui.table.th align="right">Aksi</x-ui.table.th>
                    </x-slot:head>

                    @foreach ($bkuTransactions as $tx)
                        <x-ui.table.row wire:key="pub-bku-{{ $tx->id }}">
                            <x-ui.table.td class="whitespace-nowrap font-semibold text-slate-900">
                                {{ $tx->receipt_number ?: '-' }}
                            </x-ui.table.td>
                            <x-ui.table.td class="whitespace-nowrap text-xs text-slate-600">
                                {{ \App\Support\Format::tanggal($tx->transaction_date) }}
                            </x-ui.table.td>
                            <x-ui.table.td>
                                <p class="max-w-md font-medium text-slate-800">{{ $tx->description }}</p>
                                <p class="text-[11px] text-slate-500">
                                    {{ $tx->penyedia?->nama ?? '-' }}
                                </p>
                            </x-ui.table.td>
                            <x-ui.table.td align="right" numeric class="whitespace-nowrap font-semibold text-slate-900">
                                {{ $fmtRp((float) $tx->amount) }}
                            </x-ui.table.td>
                            <x-ui.table.td align="right" class="whitespace-nowrap">
                                <x-ui.button
                                    variant="secondary"
                                    size="xs"
                                    icon="eye"
                                    wire:click="openTransactionDetail({{ $tx->id }})"
                                >
                                    Detail
                                </x-ui.button>
                            </x-ui.table.td>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>

                @if ($bkuTransactions->hasPages())
                    <div class="border-t border-slate-100 px-5 py-3">
                        {{ $bkuTransactions->links() }}
                    </div>
                @endif
            @endif
        </x-ui.card>

    {{-- TAB 3: BUKU BANK (Web Ringkas) --}}
    @elseif ($activeTab === 'bank' && $bukuBankReport)
        <div class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-slate-500">Penerimaan Bank ({{ $bukuBankReport['meta']['period_footer_label'] }})</p>
                    <p class="mt-1 text-lg font-bold text-emerald-700 tabular-nums">{{ $fmtRp($bukuBankReport['totals']['penerimaan']) }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-slate-500">Pengeluaran / Tarik Tunai</p>
                    <p class="mt-1 text-lg font-bold text-rose-700 tabular-nums">{{ $fmtRp($bukuBankReport['totals']['pengeluaran']) }}</p>
                </div>
                <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 shadow-xs">
                    <p class="text-xs font-medium text-indigo-700">Saldo Akhir Bank</p>
                    <p class="mt-1 text-lg font-bold text-indigo-950 tabular-nums">{{ $fmtRp($bukuBankReport['closing']['total']) }}</p>
                </div>
            </div>

            <x-ui.card title="Buku Kas Pembantu Bank" subtitle="Menampilkan mutasi bank Tahun {{ $targetBudgetYear }} ({{ $bukuBankReport['meta']['period_label'] }})." :padding="false">
                @if ($bukuBankReport['rows'] === [])
                    <div class="p-6">
                        <x-ui.empty-state compact icon="landmark" title="Belum ada mutasi bank" description="Tidak ada catatan Buku Kas Pembantu Bank pada periode yang dipilih." />
                    </div>
                @else
                    <x-ui.table class="rounded-none border-0">
                        <x-slot:head>
                            <x-ui.table.th>Tanggal</x-ui.table.th>
                            <x-ui.table.th>No. Bukti</x-ui.table.th>
                            <x-ui.table.th>Uraian</x-ui.table.th>
                            <x-ui.table.th align="right">Penerimaan</x-ui.table.th>
                            <x-ui.table.th align="right">Pengeluaran</x-ui.table.th>
                            <x-ui.table.th align="right">Saldo</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($bukuBankReport['rows'] as $row)
                            <x-ui.table.row>
                                <x-ui.table.td class="whitespace-nowrap text-xs">{{ $row['tanggal'] }}</x-ui.table.td>
                                <x-ui.table.td class="whitespace-nowrap text-xs font-medium">{{ $row['no_bukti'] }}</x-ui.table.td>
                                <x-ui.table.td class="text-xs text-slate-800">{{ $row['uraian'] }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs text-emerald-700">{{ number_format($row['penerimaan'], 0, ',', '.') }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs text-rose-700">{{ number_format($row['pengeluaran'], 0, ',', '.') }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs font-semibold text-slate-900">{{ number_format($row['saldo'], 0, ',', '.') }}</x-ui.table.td>
                            </x-ui.table.row>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-ui.card>
        </div>

    {{-- TAB 4: BUKU TUNAI (Web Ringkas) --}}
    @elseif ($activeTab === 'tunai' && $bukuTunaiReport)
        <div class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-slate-500">Penerimaan Tunai ({{ $bukuTunaiReport['meta']['period_footer_label'] }})</p>
                    <p class="mt-1 text-lg font-bold text-emerald-700 tabular-nums">{{ $fmtRp($bukuTunaiReport['totals']['penerimaan']) }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-slate-500">Pengeluaran Tunai</p>
                    <p class="mt-1 text-lg font-bold text-rose-700 tabular-nums">{{ $fmtRp($bukuTunaiReport['totals']['pengeluaran']) }}</p>
                </div>
                <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 shadow-xs">
                    <p class="text-xs font-medium text-indigo-700">Saldo Akhir Kas Tunai</p>
                    <p class="mt-1 text-lg font-bold text-indigo-950 tabular-nums">{{ $fmtRp($bukuTunaiReport['closing']['total']) }}</p>
                </div>
            </div>

            <x-ui.card title="Buku Kas Pembantu Tunai" subtitle="Menampilkan mutasi kas tunai Tahun {{ $targetBudgetYear }} ({{ $bukuTunaiReport['meta']['period_label'] }})." :padding="false">
                @if ($bukuTunaiReport['rows'] === [])
                    <div class="p-6">
                        <x-ui.empty-state compact icon="wallet" title="Belum ada mutasi tunai" description="Tidak ada catatan Buku Kas Pembantu Tunai pada periode yang dipilih." />
                    </div>
                @else
                    <x-ui.table class="rounded-none border-0">
                        <x-slot:head>
                            <x-ui.table.th>Tanggal</x-ui.table.th>
                            <x-ui.table.th>No. Bukti</x-ui.table.th>
                            <x-ui.table.th>Uraian</x-ui.table.th>
                            <x-ui.table.th align="right">Penerimaan</x-ui.table.th>
                            <x-ui.table.th align="right">Pengeluaran</x-ui.table.th>
                            <x-ui.table.th align="right">Saldo</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($bukuTunaiReport['rows'] as $row)
                            <x-ui.table.row>
                                <x-ui.table.td class="whitespace-nowrap text-xs">{{ $row['tanggal'] }}</x-ui.table.td>
                                <x-ui.table.td class="whitespace-nowrap text-xs font-medium">{{ $row['no_bukti'] }}</x-ui.table.td>
                                <x-ui.table.td class="text-xs text-slate-800">{{ $row['uraian'] }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs text-emerald-700">{{ number_format($row['penerimaan'], 0, ',', '.') }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs text-rose-700">{{ number_format($row['pengeluaran'], 0, ',', '.') }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs font-semibold text-slate-900">{{ number_format($row['saldo'], 0, ',', '.') }}</x-ui.table.td>
                            </x-ui.table.row>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-ui.card>
        </div>

    {{-- TAB 5: BUKU PAJAK (Web Ringkas) --}}
    @elseif ($activeTab === 'pajak' && $bukuPajakReport)
        @php
            $tPajak = $bukuPajakReport['totals'];
            $totalPungut = $tPajak['ppn'] + $tPajak['pph_21'] + $tPajak['pph_22'] + $tPajak['pph_23'] + $tPajak['pph_4'] + $tPajak['sspd'];
        @endphp
        <div class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-slate-500">Total Pungutan Pajak ({{ $bukuPajakReport['meta']['period_footer_label'] }})</p>
                    <p class="mt-1 text-lg font-bold text-emerald-700 tabular-nums">{{ $fmtRp($totalPungut) }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-medium text-slate-500">Total Setoran Pajak</p>
                    <p class="mt-1 text-lg font-bold text-rose-700 tabular-nums">{{ $fmtRp($tPajak['pengeluaran']) }}</p>
                </div>
                <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 shadow-xs">
                    <p class="text-xs font-medium text-indigo-700">Saldo Pajak Belum Disetor</p>
                    <p class="mt-1 text-lg font-bold text-indigo-950 tabular-nums">{{ $fmtRp($tPajak['saldo']) }}</p>
                </div>
            </div>

            <x-ui.card title="Buku Pembantu Pajak" subtitle="Menampilkan pungutan &amp; setoran pajak Tahun {{ $targetBudgetYear }} ({{ $bukuPajakReport['meta']['period_label'] }})." :padding="false">
                @if ($bukuPajakReport['rows'] === [])
                    <div class="p-6">
                        <x-ui.empty-state compact icon="percent" title="Belum ada transaksi pajak" description="Tidak ada catatan Buku Pembantu Pajak pada periode yang dipilih." />
                    </div>
                @else
                    <x-ui.table class="rounded-none border-0">
                        <x-slot:head>
                            <x-ui.table.th>Tanggal</x-ui.table.th>
                            <x-ui.table.th>No. Kode</x-ui.table.th>
                            <x-ui.table.th>Uraian</x-ui.table.th>
                            <x-ui.table.th align="right">PPN</x-ui.table.th>
                            <x-ui.table.th align="right">PPh 21</x-ui.table.th>
                            @if ($bukuPajakReport['has_pph_22'])
                                <x-ui.table.th align="right">PPh 22</x-ui.table.th>
                            @endif
                            <x-ui.table.th align="right">PPh 23</x-ui.table.th>
                            <x-ui.table.th align="right">PPh 4</x-ui.table.th>
                            <x-ui.table.th align="right">SSPD</x-ui.table.th>
                            <x-ui.table.th align="right">Setor</x-ui.table.th>
                            <x-ui.table.th align="right">Saldo</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($bukuPajakReport['rows'] as $row)
                            <x-ui.table.row>
                                <x-ui.table.td class="whitespace-nowrap text-xs">{{ $row['tanggal'] }}</x-ui.table.td>
                                <x-ui.table.td class="whitespace-nowrap text-xs font-medium">{{ $row['no_kode'] }}</x-ui.table.td>
                                <x-ui.table.td class="text-xs text-slate-800">{{ $row['uraian'] }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs">{{ number_format($row['ppn'], 0, ',', '.') }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs">{{ number_format($row['pph_21'], 0, ',', '.') }}</x-ui.table.td>
                                @if ($bukuPajakReport['has_pph_22'])
                                    <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs">{{ number_format($row['pph_22'], 0, ',', '.') }}</x-ui.table.td>
                                @endif
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs">{{ number_format($row['pph_23'], 0, ',', '.') }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs">{{ number_format($row['pph_4'], 0, ',', '.') }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs">{{ number_format($row['sspd'], 0, ',', '.') }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs text-rose-700">{{ number_format($row['pengeluaran'], 0, ',', '.') }}</x-ui.table.td>
                                <x-ui.table.td align="right" numeric class="whitespace-nowrap text-xs font-semibold text-slate-900">{{ number_format($row['saldo'], 0, ',', '.') }}</x-ui.table.td>
                            </x-ui.table.row>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-ui.card>
        </div>
    @endif

    {{-- Modal Detail Dokumen Transaksi (Tab BKU) --}}
    @if ($detailTransaction)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
            x-data
            x-on:keydown.escape.window="$wire.closeTransactionDetail()"
        >
            <div class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-bold text-indigo-700">
                                {{ $detailTransaction->receipt_number ?: 'Transaksi' }}
                            </span>
                            <span class="text-xs text-slate-500">
                                {{ \App\Support\Format::tanggal($detailTransaction->transaction_date) }}
                            </span>
                            <span class="text-xs font-bold text-slate-900">
                                • {{ $fmtRp((float) $detailTransaction->amount) }}
                            </span>
                        </div>
                        <h3 class="mt-1 text-sm font-semibold text-slate-900">
                            {{ $detailTransaction->description }}
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Penyedia / Penerima: {{ $detailTransaction->penyedia?->nama ?? '-' }}
                        </p>
                    </div>

                    <button
                        type="button"
                        wire:click="closeTransactionDetail"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Tutup modal detail"
                    >
                        <x-ui.icon name="x" class="h-5 w-5" />
                    </button>
                </div>

                {{-- Rincian Item --}}
                @if ($detailTransaction->items->isNotEmpty())
                    <div class="border-b border-slate-200 bg-slate-50/70 px-5 py-3">
                        <p class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Rincian Item Belanja</p>
                        <div class="max-h-32 overflow-y-auto rounded-lg border border-slate-200 bg-white">
                            <table class="min-w-full divide-y divide-slate-100 text-xs">
                                <thead class="bg-slate-50 text-slate-500">
                                    <tr>
                                        <th class="px-3 py-1.5 text-left font-medium">Uraian Barang / Jasa</th>
                                        <th class="px-3 py-1.5 text-right font-medium">Qty</th>
                                        <th class="px-3 py-1.5 text-right font-medium">Harga Satuan</th>
                                        <th class="px-3 py-1.5 text-right font-medium">Total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($detailTransaction->items as $item)
                                        <tr>
                                            <td class="px-3 py-1.5 text-slate-800">{{ $item->item_name }}</td>
                                            <td class="px-3 py-1.5 text-right tabular-nums">{{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }} {{ $item->unit }}</td>
                                            <td class="px-3 py-1.5 text-right tabular-nums">{{ $fmtRp((float) $item->unit_price) }}</td>
                                            <td class="px-3 py-1.5 text-right font-medium tabular-nums">{{ $fmtRp((float) $item->total_price) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- Pilih Dokumen --}}
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-2.5">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach ($detailDocOptions as $docOpt)
                            <button
                                type="button"
                                wire:click="setDetailDocTab('{{ $docOpt['key'] }}')"
                                @class([
                                    'inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors',
                                    'bg-indigo-600 text-white' => $detailDocTab === $docOpt['key'],
                                    'bg-slate-100 text-slate-700 hover:bg-slate-200' => $detailDocTab !== $docOpt['key'],
                                ])
                            >
                                <x-ui.icon :name="$docOpt['icon']" class="h-3.5 w-3.5" />
                                <span>{{ $docOpt['label'] }}</span>
                            </button>
                        @endforeach
                    </div>

                    @if ($detailDownloadUrl)
                        <a
                            href="{{ $detailDownloadUrl }}"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                        >
                            <x-ui.icon name="download" class="h-3.5 w-3.5" />
                            Unduh PDF
                        </a>
                    @endif
                </div>

                {{-- Isi Pratinjau Dokumen / Galeri Foto --}}
                <div class="flex-1 overflow-y-auto bg-slate-100 p-4">
                    @if ($detailDocOptions === [])
                        <div class="rounded-xl border border-slate-200 bg-white p-8">
                            <x-ui.empty-state
                                compact
                                icon="file-x"
                                title="Belum ada dokumen yang digenerate"
                                description="Dokumen transaksi ini (BKP, Nota, BAST/Surat, maupun Foto) belum digenerate atau diunggah oleh bendahara."
                            />
                        </div>
                    @elseif ($detailDocTab === 'foto')
                        @if ($detailTransaction->attachments->isEmpty())
                            <x-ui.empty-state compact icon="image" title="Belum ada foto" description="Tidak ada foto dokumentasi pada transaksi ini." />
                        @else
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                @foreach ($detailTransaction->attachments->sortBy('sort_order') as $photo)
                                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                                        <img
                                            src="{{ route('publikasi.transaction.photo', ['slug' => $institution->public_slug, 'transaction' => $detailTransaction->id, 'attachment' => $photo->id]) }}"
                                            alt="{{ $photo->description ?: 'Foto dokumentasi' }}"
                                            class="h-64 w-full object-contain bg-slate-50"
                                        />
                                        @if ($photo->description)
                                            <p class="border-t border-slate-100 px-3 py-2 text-xs text-slate-700">{{ $photo->description }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @elseif ($detailPreviewUrl)
                        <iframe
                            title="Pratinjau Dokumen Transaksi"
                            src="{{ $detailPreviewUrl }}"
                            class="h-[520px] w-full rounded-lg border border-slate-300 bg-white"
                        ></iframe>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
