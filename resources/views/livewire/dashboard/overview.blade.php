<div class="space-y-6">
    {{-- Stat Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($statCards as $card)
            <x-ui.stat-card
                :label="$card['label']"
                :value="$card['value']"
                :description="$card['description']"
                :icon="$card['icon']"
                :tone="$card['tone']"
            />
        @endforeach
    </div>

    {{-- Chart & Recent Activity --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Monthly Chart Card --}}
        <x-ui.card
            title="Grafik Transaksi Bulanan"
            subtitle="Distribusi nominal belanja per bulan (tahun berjalan)"
            class="lg:col-span-2"
        >
            <x-slot:actions>
                <x-ui.badge variant="neutral" dot>Belum ada data</x-ui.badge>
            </x-slot:actions>

            @if (empty($monthlyTotals))
                <div class="space-y-4">
                    <div
                        id="dashboard-monthly-chart"
                        x-data="{
                            init() {
                                if (!window.ApexCharts) return;
                                const chart = new window.ApexCharts(this.$el, {
                                    chart: {
                                        type: 'bar',
                                        height: 220,
                                        toolbar: { show: false },
                                        fontFamily: 'inherit',
                                    },
                                    series: [],
                                    xaxis: {
                                        categories: @js($monthlyLabels),
                                        axisBorder: { show: false },
                                        axisTicks: { show: false },
                                        labels: { style: { colors: '#94a3b8', fontSize: '11px' } },
                                    },
                                    yaxis: {
                                        labels: { style: { colors: '#94a3b8', fontSize: '11px' } },
                                    },
                                    grid: {
                                        borderColor: '#f1f5f9',
                                        strokeDashArray: 4,
                                    },
                                    noData: {
                                        text: 'Belum ada data transaksi bulanan untuk ditampilkan.',
                                        align: 'center',
                                        verticalAlign: 'middle',
                                        style: {
                                            color: '#64748b',
                                            fontSize: '13px',
                                        },
                                    },
                                });
                                chart.render();
                            }
                        }"
                        class="min-h-[220px] w-full"
                    ></div>

                    <x-ui.empty-state
                        compact
                        icon="bar-chart-3"
                        title="Grafik masih kosong"
                        description="Silakan tambah lembaga dan impor data dari database ARKAS pada tahap berikutnya untuk melihat grafik transaksi bulanan."
                    />
                </div>
            @endif
        </x-ui.card>

        {{-- Recent Activity Card --}}
        <x-ui.card
            title="Aktivitas Terbaru"
            subtitle="Riwayat impor, penyuntingan, dan pembuatan dokumen"
        >
            @if (empty($recentActivities))
                <x-ui.empty-state
                    compact
                    icon="activity"
                    title="Belum ada aktivitas"
                    description="Riwayat sinkronisasi database ARKAS dan aktivitas pengelolaan nota akan muncul di sini."
                />
            @endif
        </x-ui.card>
    </div>

    {{-- Reusable Components Quick Info / Empty Table State --}}
    <x-ui.card
        title="Daftar Transaksi Terbaru"
        subtitle="Ringkasan transaksi BKP dan status kelengkapan nota"
        :padding="false"
    >
        <x-slot:actions>
            <x-ui.button variant="secondary" size="sm" icon="refresh-cw" disabled>
                Sinkronisasi ARKAS
            </x-ui.button>
        </x-slot:actions>

        <div class="p-5">
            <x-ui.empty-state
                icon="receipt-text"
                title="Belum ada data transaksi"
                description="Database aplikasi sudah siap digunakan secara lokal. Impor transaksi dari arkas.db akan tersedia setelah modul lembaga dan impor diaktifkan."
            />
        </div>
    </x-ui.card>
</div>
