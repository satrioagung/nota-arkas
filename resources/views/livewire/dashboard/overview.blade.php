<div class="space-y-6">
    {{-- Active Context & Filter Bar --}}
    <div class="rounded-xl border border-slate-200/80 bg-white p-4 shadow-xs">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <div class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label for="dashboard-institution" class="mb-1 block text-xs font-medium text-slate-600">Lembaga</label>
                    <select
                        id="dashboard-institution"
                        wire:model.live="selectedInstitutionId"
                        @disabled($isInstitutionLocked)
                        class="block h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-slate-50 disabled:text-slate-600"
                    >
                        @unless ($isInstitutionLocked)
                            <option value="">-- Pilih Lembaga --</option>
                        @endunless
                        @foreach ($institutions as $inst)
                            <option value="{{ $inst->id }}">
                                {{ $inst->name }}{{ $inst->npsn ? ' ('.$inst->npsn.')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="dashboard-year" class="mb-1 block text-xs font-medium text-slate-600">Tahun Anggaran</label>
                    <select
                        id="dashboard-year"
                        wire:model.live="filterYear"
                        @disabled(!$activeInstitution)
                        class="block h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-slate-50 disabled:text-slate-400"
                    >
                        <option value="">Semua Tahun Anggaran</option>
                        @foreach ($availableYears as $yr)
                            <option value="{{ $yr }}">Tahun {{ $yr }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="dashboard-month" class="mb-1 block text-xs font-medium text-slate-600">Bulan</label>
                    <select
                        id="dashboard-month"
                        wire:model.live="filterMonth"
                        @disabled(!$activeInstitution)
                        class="block h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-slate-50 disabled:text-slate-400"
                    >
                        <option value="">Semua Bulan (Jan–Des)</option>
                        @foreach ($monthNames as $monthNum => $monthLabel)
                            <option value="{{ $monthNum }}">{{ $monthLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($filterYear !== '' || $filterMonth !== '')
                    <x-ui.button variant="ghost" size="sm" icon="rotate-ccw" wire:click="resetFilters">
                        Reset Filter
                    </x-ui.button>
                @endif
                <x-ui.button href="{{ route('transaksi.index') }}" variant="secondary" size="sm" icon="receipt-text">
                    Kelola Transaksi
                </x-ui.button>
                <x-ui.button href="{{ route('arkas.index') }}" variant="primary" size="sm" icon="database">
                    Sinkronisasi ARKAS
                </x-ui.button>
            </div>
        </div>
    </div>

    {{-- Onboarding / Conflict Notices --}}
    @if (!$activeInstitution)
        <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-semibold text-indigo-950">Belum ada lembaga aktif dipilih</p>
                    <p class="mt-0.5 text-xs text-indigo-800">
                        Tambahkan lembaga melalui menu Lembaga atau unggah file database ARKAS untuk membuat lembaga otomatis.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.button href="{{ route('lembaga.index') }}" variant="secondary" size="sm" icon="building-2">
                        Kelola Lembaga
                    </x-ui.button>
                    <x-ui.button href="{{ route('arkas.index') }}" variant="primary" size="sm" icon="database">
                        Impor Data ARKAS
                    </x-ui.button>
                </div>
            </div>
        </div>
    @elseif ($totalKonflik > 0 || $totalHilang > 0)
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-2.5 text-xs text-amber-900">
                    <x-ui.icon name="alert-triangle" class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                    <div>
                        <p class="font-semibold">Perhatian Sinkronisasi ARKAS</p>
                        <p class="mt-0.5">
                            @if ($totalKonflik > 0)
                                <strong>{{ $totalKonflik }}</strong> transaksi memiliki konflik sinkronisasi yang menunggu resolusi.
                            @endif
                            @if ($totalHilang > 0)
                                <strong>{{ $totalHilang }}</strong> transaksi tidak ditemukan di database ARKAS terbaru (tetap disimpan).
                            @endif
                        </p>
                    </div>
                </div>
                <x-ui.button href="{{ route('arkas.index') }}" variant="secondary" size="sm" icon="git-compare">
                    Tinjau Sinkronisasi
                </x-ui.button>
            </div>
        </div>
    @endif

    {{-- Stat Cards (8 cards: all from live DB) --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card
            label="Total Transaksi"
            :value="number_format($totalTransaksi, 0, ',', '.')"
            :description="$activeInstitution ? $activeInstitution->name : 'Belum ada data'"
            icon="receipt-text"
            tone="indigo"
        />

        <x-ui.stat-card
            label="Total Nominal Transaksi"
            :value="\App\Support\Format::rupiah($totalNominalTransaksi)"
            description="Total nilai belanja"
            icon="wallet"
            tone="emerald"
        />

        <x-ui.stat-card
            label="Memiliki Nota"
            :value="number_format($totalMemilikiNota, 0, ',', '.')"
            :description="$totalTransaksi > 0 ? number_format(($totalMemilikiNota / max(1, $totalTransaksi)) * 100, 0).'% dari transaksi' : 'Belum ada data'"
            icon="file-check-2"
            tone="sky"
        />

        <x-ui.stat-card
            label="Belum Lengkap"
            :value="number_format($totalBelumLengkap, 0, ',', '.')"
            description="Menunggu kelengkapan BKP/Nota"
            icon="clock"
            tone="amber"
        />

        <x-ui.stat-card
            label="Total Dokumen"
            :value="number_format($totalDokumen, 0, ',', '.')"
            description="Total dokumen digenerate"
            icon="files"
            tone="indigo"
        />

        <x-ui.stat-card
            label="Total Toko"
            :value="number_format($totalToko, 0, ',', '.')"
            description="Master penyedia bertipe toko"
            icon="store"
            tone="emerald"
        />

        <x-ui.stat-card
            label="Total Penyedia"
            :value="number_format($totalPenyedia, 0, ',', '.')"
            :description="$totalToko.' Toko • '.$totalPerorangan.' Perorangan'"
            icon="users"
            tone="sky"
        />

        <x-ui.stat-card
            label="Total Lembaga"
            :value="number_format($totalLembaga, 0, ',', '.')"
            :description="$totalLembaga > 0 ? 'Lembaga terdaftar' : 'Silakan tambah lembaga'"
            icon="building-2"
            tone="slate"
        />
    </div>

    {{-- Row 1 Charts: Transaksi per Bulan & Nilai Belanja per Bulan --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-ui.card
            title="Grafik Transaksi Bulanan"
            subtitle="Jumlah transaksi per bulan ({{ $filterYear !== '' ? 'Tahun '.$filterYear : 'Semua Tahun' }})."
        >
            @if ($totalTransaksi === 0)
                <x-ui.empty-state
                    compact
                    icon="bar-chart-3"
                    title="Belum ada data transaksi"
                    description="Grafik jumlah transaksi per bulan akan tampil otomatis setelah data ARKAS diimpor."
                />
            @else
                <div
                    wire:key="chart-tx-count-{{ $chartRenderKey }}"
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
                        destroy() {
                            this.chart?.destroy();
                        }
                    }"
                >
                    <div x-ref="canvas" id="dashboard-monthly-chart" class="min-h-[280px]"></div>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card
            title="Nilai Belanja per Bulan"
            subtitle="Akumulasi nominal belanja BKP per bulan ({{ $filterYear !== '' ? 'Tahun '.$filterYear : 'Semua Tahun' }})."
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
                    wire:key="chart-monthly-spend-{{ $chartRenderKey }}"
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
                                            : 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(val))
                                    }
                                },
                                grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
                                tooltip: { y: { formatter: (val) => formatRp(val) } }
                            };
                            this.chart = new window.ApexCharts(this.$refs.canvas, options);
                            this.chart.render();
                        },
                        destroy() {
                            this.chart?.destroy();
                        }
                    }"
                >
                    <div x-ref="canvas" id="dashboard-monthly-spend-chart" class="min-h-[280px]"></div>
                </div>
            @endif
        </x-ui.card>
    </div>

    {{-- Row 2 Charts: Distribusi Status & Top 10 Toko --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-ui.card
            title="Distribusi Transaksi Berdasarkan Status"
            subtitle="Proporsi kelengkapan dan status generate dokumen transaksi."
        >
            @if ($totalTransaksi === 0)
                <x-ui.empty-state
                    compact
                    icon="pie-chart"
                    title="Belum ada data transaksi"
                    description="Distribusi status akan tampil setelah transaksi tersedia."
                />
            @else
                <div
                    wire:key="chart-status-dist-{{ $chartRenderKey }}"
                    x-data="{
                        chart: null,
                        init() {
                            if (typeof window.ApexCharts === 'undefined') return;
                            const options = {
                                chart: { type: 'donut', height: 280, fontFamily: 'inherit' },
                                labels: @js($statusDistribution['labels']),
                                series: @js($statusDistribution['series']),
                                colors: ['#10b981', '#0ea5e9', '#f59e0b'],
                                legend: { position: 'bottom' },
                                dataLabels: { enabled: true },
                                plotOptions: {
                                    pie: {
                                        donut: {
                                            size: '62%',
                                            labels: {
                                                show: true,
                                                total: {
                                                    show: true,
                                                    label: 'Total',
                                                    formatter: () => @js($totalTransaksi).' transaksi'
                                                }
                                            }
                                        }
                                    }
                                }
                            };
                            this.chart = new window.ApexCharts(this.$refs.canvas, options);
                            this.chart.render();
                        },
                        destroy() {
                            this.chart?.destroy();
                        }
                    }"
                >
                    <div x-ref="canvas" id="dashboard-status-chart" class="min-h-[280px]"></div>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card
            title="Top 10 Toko Berdasarkan Nilai Transaksi"
            subtitle="Peringkat toko penyedia dengan total nilai belanja tertinggi."
        >
            @if (empty($topStores['labels']))
                <x-ui.empty-state
                    compact
                    icon="store"
                    title="Belum ada data toko transaksi"
                    description="Peringkat Top 10 toko akan tampil setelah transaksi terhubung dengan penyedia bertipe Toko."
                />
            @else
                <div
                    wire:key="chart-top-stores-{{ $chartRenderKey }}"
                    x-data="{
                        chart: null,
                        init() {
                            if (typeof window.ApexCharts === 'undefined') return;
                            const formatRp = (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v || 0));
                            const options = {
                                chart: { type: 'bar', height: 280, toolbar: { show: false }, fontFamily: 'inherit' },
                                series: [{ name: 'Nilai Transaksi', data: @js($topStores['series']) }],
                                xaxis: {
                                    categories: @js($topStores['labels']),
                                    labels: {
                                        formatter: (val) => val >= 1000000
                                            ? (val / 1000000).toFixed(1) + ' Jt'
                                            : new Intl.NumberFormat('id-ID').format(Math.round(val))
                                    }
                                },
                                colors: ['#0284c7'],
                                plotOptions: {
                                    bar: { horizontal: true, borderRadius: 5, barHeight: '60%' }
                                },
                                dataLabels: { enabled: false },
                                grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
                                tooltip: { y: { formatter: (val) => formatRp(val) } }
                            };
                            this.chart = new window.ApexCharts(this.$refs.canvas, options);
                            this.chart.render();
                        },
                        destroy() {
                            this.chart?.destroy();
                        }
                    }"
                >
                    <div x-ref="canvas" id="dashboard-top-stores-chart" class="min-h-[280px]"></div>
                </div>
            @endif
        </x-ui.card>
    </div>

    {{-- Bottom Row: Recent Transactions & Activity Feed --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-ui.card
            class="lg:col-span-2"
            title="Transaksi Terbaru"
            subtitle="Daftar transaksi terkini sesuai lembaga dan filter yang dipilih."
            :padding="false"
        >
            @if ($recentTransactions->isEmpty())
                <div class="p-6">
                    <x-ui.empty-state
                        compact
                        icon="receipt-text"
                        title="Belum ada data transaksi"
                        description="Belum ada transaksi untuk filter atau lembaga ini."
                    />
                </div>
            @else
                <x-ui.table class="rounded-none border-0">
                    <x-slot:head>
                        <x-ui.table.th>No. Bukti</x-ui.table.th>
                        <x-ui.table.th>Tanggal</x-ui.table.th>
                        <x-ui.table.th>Uraian &amp; Penyedia</x-ui.table.th>
                        <x-ui.table.th>Status</x-ui.table.th>
                        <x-ui.table.th align="right">Nominal</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($recentTransactions as $tx)
                        <x-ui.table.row wire:key="dash-tx-{{ $tx->id }}">
                            <x-ui.table.td class="whitespace-nowrap font-medium text-slate-900">
                                <a href="{{ route('transaksi.show', $tx) }}" class="text-indigo-700 hover:underline">
                                    {{ $tx->receipt_number ?: '-' }}
                                </a>
                            </x-ui.table.td>
                            <x-ui.table.td class="whitespace-nowrap text-xs text-slate-600">
                                {{ \App\Support\Format::tanggal($tx->transaction_date) }}
                            </x-ui.table.td>
                            <x-ui.table.td>
                                <p class="max-w-xs truncate font-medium text-slate-800" title="{{ $tx->description }}">
                                    {{ $tx->description }}
                                </p>
                                <p class="text-[11px] text-slate-500">
                                    {{ $tx->penyedia?->nama ?? 'Belum ada penyedia' }}
                                </p>
                            </x-ui.table.td>
                            <x-ui.table.td>
                                <x-ui.badge :variant="\App\Services\TransactionStatusService::statusVariant($tx->status)" dot>
                                    {{ \App\Services\TransactionStatusService::statusLabel($tx->status) }}
                                </x-ui.badge>
                            </x-ui.table.td>
                            <x-ui.table.td align="right" numeric class="font-medium text-slate-900">
                                {{ \App\Support\Format::rupiah($tx->amount) }}
                            </x-ui.table.td>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>

        <x-ui.card
            title="Aktivitas Terbaru"
            subtitle="Log sinkronisasi, edit manual, dan generate dokumen."
        >
            @if ($recentActivities->isEmpty())
                <x-ui.empty-state
                    compact
                    icon="history"
                    title="Belum ada data transaksi"
                    description="Riwayat sinkronisasi ARKAS, edit transaksi, dan generate PDF akan tercatat di sini."
                />
            @else
                <ul class="space-y-3">
                    @foreach ($recentActivities as $act)
                        <li class="flex items-start gap-2.5 border-b border-slate-100 pb-2.5 last:border-b-0 last:pb-0 text-xs">
                            <span class="mt-1 h-2 w-2 shrink-0 rounded-full {{ $act['tone'] === 'amber' ? 'bg-amber-500' : ($act['tone'] === 'emerald' ? 'bg-emerald-500' : 'bg-indigo-500') }}"></span>
                            <div class="min-w-0 flex-1">
                                <p class="font-medium text-slate-800">{{ $act['title'] }}</p>
                                <p class="truncate text-slate-500" title="{{ $act['subtitle'] }}">{{ $act['subtitle'] }}</p>
                                @if ($act['timestamp'])
                                    <p class="mt-0.5 text-[11px] text-slate-400">
                                        {{ \App\Support\Format::tanggal($act['timestamp']) }}
                                        {{ $act['timestamp']->timezone('Asia/Jakarta')->format('H:i') }} WIB
                                    </p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    </div>
</div>
