<div class="space-y-6">
    {{-- Last Import Result Banner --}}
    @if ($lastImportSummary)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3">
                    <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                        <x-ui.icon name="check-circle-2" class="h-4 w-4" />
                    </div>
                    <div>
                        <p class="font-semibold">
                            {{ !empty($lastImportSummary['is_sync']) ? 'Sinkronisasi Database ARKAS Berhasil' : 'Impor Database ARKAS Berhasil' }}
                        </p>
                        <p class="mt-0.5 text-xs text-emerald-800">
                            File <span class="font-medium">{{ $lastImportSummary['filename'] }}</span> ke
                            <span class="font-medium">{{ $lastImportSummary['institution_name'] }}</span>
                            ({{ $lastImportSummary['academic_year'] ? 'Tahun Anggaran '.$lastImportSummary['academic_year'] : 'Semua Tahun' }}):
                            <span class="font-semibold">{{ $lastImportSummary['imported_records'] }}</span> transaksi baru,
                            @if (!empty($lastImportSummary['is_sync']))
                                <span class="font-semibold">{{ $lastImportSummary['updated_records'] ?? 0 }}</span> diperbarui,
                                <span class="font-semibold">{{ $lastImportSummary['unchanged_records'] ?? 0 }}</span> tidak berubah,
                                <span class="font-semibold">{{ $lastImportSummary['conflict_records'] ?? 0 }}</span> konflik,
                                <span class="font-semibold">{{ $lastImportSummary['missing_records'] ?? 0 }}</span> hilang dari sumber.
                            @else
                                <span class="font-semibold">{{ $lastImportSummary['skipped_records'] }}</span> dilewati (duplikat / tidak terpetakan).
                            @endif
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.button href="{{ route('dashboard') }}" variant="secondary" size="sm" icon="layout-dashboard">
                        Lihat Dashboard
                    </x-ui.button>
                </div>
            </div>
        </div>
    @endif

    {{-- Error Banner --}}
    @if ($errorMessage)
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
            <div class="flex items-start gap-2.5">
                <x-ui.icon name="alert-circle" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
                <div>
                    <p class="font-semibold">Validasi / Pembacaan Database Gagal</p>
                    <p class="mt-0.5">{{ $errorMessage }}</p>
                </div>
            </div>
        </div>
    @endif

    {{-- Step 1: Upload Database Card --}}
    @if (! $preview)
        <x-ui.card
            title="Unggah Database ARKAS (.db / .sqlite)"
            subtitle="File dibaca secara read-only pada direktori sementara terisolasi dan tidak mengubah database sumber maupun menimpa database aplikasi."
        >
            <div
                x-data="{
                    uploading: false,
                    progress: 0,
                    statusText: '',
                    localError: '',
                    dragOver: false,
                    async handleFiles(files) {
                        const file = files?.[0];
                        if (!file) return;
                        this.localError = '';

                        const ext = file.name.split('.').pop().toLowerCase();
                        if (!['db', 'sqlite', 'sqlite3'].includes(ext)) {
                            this.localError = 'Ekstensi file tidak valid. Pilih file .db atau .sqlite.';
                            return;
                        }
                        if (file.size > 157286400) {
                            this.localError = 'Ukuran file melebihi batas maksimum 150 MB.';
                            return;
                        }

                        const chunkSize = 1024 * 1024; // 1 MB per chunk agar aman pada semua konfigurasi PHP
                        const totalChunks = Math.max(1, Math.ceil(file.size / chunkSize));
                        const uploadId = (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
                            const r = Math.random() * 16 | 0;
                            return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
                        }));
                        const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';

                        this.uploading = true;
                        this.progress = 0;
                        this.statusText = 'Mengunggah dan memvalidasi signature SQLite...';

                        try {
                            let finalPayload = null;
                            for (let i = 0; i < totalChunks; i++) {
                                const start = i * chunkSize;
                                const end = Math.min(file.size, start + chunkSize);
                                const formData = new FormData();
                                formData.append('upload_id', uploadId);
                                formData.append('chunk_index', String(i));
                                formData.append('total_chunks', String(totalChunks));
                                formData.append('original_name', file.name);
                                formData.append('chunk', file.slice(start, end), file.name + '.part');

                                const res = await fetch(@js(route('arkas.upload-chunk')), {
                                    method: 'POST',
                                    headers: {
                                        'X-CSRF-TOKEN': csrf,
                                        'Accept': 'application/json',
                                    },
                                    body: formData,
                                });

                                const payload = await res.json();
                                if (!res.ok) {
                                    throw new Error(payload?.message || 'Gagal mengunggah potongan file database.');
                                }
                                finalPayload = payload;
                                this.progress = Math.round(((i + 1) / totalChunks) * 100);
                            }

                            this.statusText = 'Membaca struktur & memetakan transaksi ARKAS...';
                            await $wire.prepareStagedUpload(
                                finalPayload.token,
                                finalPayload.original_name,
                                Boolean(finalPayload.decrypted)
                            );
                        } catch (err) {
                            this.localError = err?.message || 'Terjadi kesalahan saat mengunggah database.';
                            window.toast(this.localError, 'error');
                        } finally {
                            this.uploading = false;
                            this.$refs.fileInput.value = '';
                        }
                    }
                }"
                class="space-y-4"
            >
                <div
                    x-on:dragover.prevent="dragOver = true"
                    x-on:dragleave.prevent="dragOver = false"
                    x-on:drop.prevent="dragOver = false; handleFiles($event.dataTransfer.files)"
                    :class="dragOver ? 'border-indigo-400 bg-indigo-50/40' : 'border-slate-200 bg-slate-50/50'"
                    class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed px-6 py-10 text-center transition-colors"
                >
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-white text-indigo-600 shadow-xs ring-1 ring-slate-200">
                        <x-ui.icon name="database" class="h-6 w-6" />
                    </div>

                    <h3 class="mt-3 text-sm font-semibold text-slate-900">
                        Pilih atau seret file database ARKAS
                    </h3>
                    <p class="mt-1 max-w-md text-xs text-slate-500">
                        Mendukung format <span class="font-medium text-slate-700">.db</span> dan <span class="font-medium text-slate-700">.sqlite</span>
                        (maksimal 150 MB), misalnya <code class="rounded bg-slate-200/70 px-1 py-0.5 text-[11px]">sd-arkas.db</code>.
                    </p>

                    <input
                        x-ref="fileInput"
                        type="file"
                        accept=".db,.sqlite,.sqlite3"
                        class="hidden"
                        x-on:change="handleFiles($event.target.files)"
                    >

                    <div class="mt-4">
                        <x-ui.button
                            variant="primary"
                            icon="upload"
                            x-on:click="$refs.fileInput.click()"
                            x-bind:disabled="uploading"
                        >
                            Pilih File Database
                        </x-ui.button>
                    </div>
                </div>

                {{-- Upload Progress --}}
                <div x-show="uploading" x-cloak class="rounded-lg border border-indigo-100 bg-indigo-50/60 p-4">
                    <div class="flex items-center justify-between text-xs font-medium text-indigo-900">
                        <span x-text="statusText"></span>
                        <span class="tabular-nums" x-text="progress + '%'"></span>
                    </div>
                    <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-indigo-100">
                        <div class="h-full rounded-full bg-indigo-600 transition-all duration-150" :style="'width: ' + progress + '%'"></div>
                    </div>
                </div>

                <div x-show="localError" x-cloak class="rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-700">
                    <span x-text="localError"></span>
                </div>
            </div>
        </x-ui.card>
    @else
        {{-- Step 2: Preview & Confirmation --}}
        <x-ui.card
            title="Pratinjau Data ARKAS"
            :subtitle="'File sumber: '.$originalFilename"
        >
            <x-slot:actions>
                @if ($wasDecrypted)
                    <x-ui.badge variant="success" dot>Didekripsi (SQLCipher legacy=4)</x-ui.badge>
                @else
                    <x-ui.badge variant="info" dot>SQLite Standar • Read-Only</x-ui.badge>
                @endif
            </x-slot:actions>

            <div class="space-y-6">
                {{-- School Identity & Target Institution + Fiscal Year Selection --}}
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/60 p-4">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Identitas Sekolah Terdeteksi</p>
                        <h3 class="mt-1.5 text-base font-semibold text-slate-900">
                            {{ $preview['school']['nama'] ?? 'Nama Sekolah Tidak Ditemukan' }}
                        </h3>
                        <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
                            <div>
                                <dt class="text-slate-400">NPSN</dt>
                                <dd class="font-medium text-slate-800 tabular-nums">{{ $preview['school']['npsn'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Telepon</dt>
                                <dd class="font-medium text-slate-800">{{ $preview['school']['telepon'] ?? '-' }}</dd>
                            </div>
                            <div class="col-span-2">
                                <dt class="text-slate-400">Alamat</dt>
                                <dd class="font-medium text-slate-800">{{ $preview['school']['alamat'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Kepala Sekolah</dt>
                                <dd class="font-medium text-slate-800">{{ $preview['school']['kepsek'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Bendahara</dt>
                                <dd class="font-medium text-slate-800">{{ $preview['school']['bendahara'] ?? '-' }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="space-y-4 rounded-xl border border-slate-200/80 bg-white p-4">
                        <div>
                            <label for="select-academic-year" class="mb-1.5 block text-xs font-medium text-slate-700">
                                Filter Tahun Anggaran Sumber
                            </label>
                            <select
                                id="select-academic-year"
                                wire:model.live="selectedYear"
                                class="block h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 focus:outline-none"
                            >
                                <option value="all">Semua Tahun Anggaran</option>
                                @foreach ($preview['years'] as $yearInfo)
                                    <option value="{{ $yearInfo['tahun_anggaran'] }}">
                                        Tahun {{ $yearInfo['tahun_anggaran'] }} ({{ $yearInfo['tx_count'] }} transaksi • {{ \App\Support\Format::rupiah($yearInfo['total_amount']) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="space-y-2">
                            <p class="text-xs font-medium text-slate-700">Lembaga Tujuan Impor</p>

                            @unless ($isInstitutionLocked)
                                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-2.5 text-xs">
                                    <input type="radio" wire:model.live="targetMode" value="create_from_arkas" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                                    <span>
                                        <span class="font-semibold text-slate-900">Gunakan / Buat Otomatis dari Identitas ARKAS</span>
                                        <span class="block text-slate-500">Mencocokkan berdasarkan NPSN, atau membuat lembaga baru jika belum terdaftar.</span>
                                    </span>
                                </label>
                            @endunless

                            @if ($institutions->isNotEmpty())
                                <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-2.5 text-xs">
                                    @unless ($isInstitutionLocked)
                                        <input type="radio" wire:model.live="targetMode" value="existing" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                                    @endunless
                                    <span class="flex-1 space-y-1.5">
                                        <span class="font-semibold text-slate-900">
                                            {{ $isInstitutionLocked ? 'Lembaga Akun Anda' : 'Impor ke Lembaga Terdaftar' }}
                                        </span>
                                        <select
                                            wire:model.live="targetInstitutionId"
                                            @disabled($targetMode === 'create_from_arkas' || $isInstitutionLocked)
                                            class="block h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 text-xs text-slate-800 disabled:bg-slate-50 disabled:text-slate-600"
                                        >
                                            @foreach ($institutions as $inst)
                                                <option value="{{ $inst->id }}">
                                                    {{ $inst->name }} {{ $inst->npsn ? '(NPSN '.$inst->npsn.')' : '' }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </span>
                                </label>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Preview Metrics --}}
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    <x-ui.stat-card
                        label="Transaksi (No. Bukti)"
                        :value="number_format($preview['total_transactions'], 0, ',', '.')"
                        :description="number_format($preview['total_items'] ?? $preview['total_transactions'], 0, ',', '.').' rincian item'"
                        icon="receipt-text"
                        tone="indigo"
                    />
                    <x-ui.stat-card
                        label="Dengan Nota"
                        :value="number_format($preview['with_nota_count'], 0, ',', '.')"
                        icon="file-check"
                        tone="emerald"
                    />
                    <x-ui.stat-card
                        label="Tanpa Nota"
                        :value="number_format($preview['without_nota_count'], 0, ',', '.')"
                        icon="file-minus"
                        tone="amber"
                    />
                    <x-ui.stat-card
                        label="Total Nominal"
                        :value="\App\Support\Format::rupiah($preview['total_amount'])"
                        icon="wallet"
                        tone="sky"
                    />
                    <x-ui.stat-card
                        label="Potensi Duplikat"
                        :value="number_format($preview['duplicate_count'], 0, ',', '.')"
                        description="Akan dilewati"
                        icon="copy-check"
                        tone="slate"
                    />
                    <x-ui.stat-card
                        label="Tidak Terpetakan"
                        :value="number_format($preview['unmapped_count'], 0, ',', '.')"
                        icon="alert-triangle"
                        tone="amber"
                    />
                </div>

                {{-- Synchronization Preview Panel (when institution already has transactions) --}}
                @if ($syncPreview && ($syncPreview['has_existing_data'] ?? false))
                    @php
                        $sc = $syncPreview['counts'] ?? [];
                        $beforeNom = (float) ($syncPreview['before_total_amount'] ?? 0);
                        $afterNom = (float) ($syncPreview['after_total_amount'] ?? 0);
                        $deltaNom = $afterNom - $beforeNom;
                    @endphp
                    <div class="rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 space-y-4">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-sm font-semibold text-indigo-950">Pratinjau Sinkronisasi Database ARKAS</p>
                                <p class="text-xs text-indigo-800">
                                    Perbandingan berdasarkan <code class="rounded bg-white/80 px-1 py-0.5 text-[11px]">institution_id + source_transaction_id</code>.
                                    Edit manual tetap dilindungi dan transaksi yang hilang tidak akan dihapus otomatis.
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-5">
                            <div class="rounded-lg border border-emerald-200 bg-white p-3">
                                <p class="text-[11px] font-medium text-slate-500">Transaksi Baru</p>
                                <p class="mt-0.5 text-lg font-bold text-emerald-700">{{ number_format($sc['new'] ?? 0, 0, ',', '.') }}</p>
                            </div>
                            <div class="rounded-lg border border-sky-200 bg-white p-3">
                                <p class="text-[11px] font-medium text-slate-500">Diperbarui</p>
                                <p class="mt-0.5 text-lg font-bold text-sky-700">{{ number_format($sc['updated'] ?? 0, 0, ',', '.') }}</p>
                            </div>
                            <div class="rounded-lg border border-slate-200 bg-white p-3">
                                <p class="text-[11px] font-medium text-slate-500">Tidak Berubah</p>
                                <p class="mt-0.5 text-lg font-bold text-slate-700">{{ number_format($sc['unchanged'] ?? 0, 0, ',', '.') }}</p>
                            </div>
                            <div class="rounded-lg border border-amber-200 bg-white p-3">
                                <p class="text-[11px] font-medium text-slate-500">Konflik (Ada Edit Manual)</p>
                                <p class="mt-0.5 text-lg font-bold text-amber-700">{{ number_format($sc['conflict'] ?? 0, 0, ',', '.') }}</p>
                            </div>
                            <div class="rounded-lg border border-rose-200 bg-white p-3">
                                <p class="text-[11px] font-medium text-slate-500">Hilang dari Sumber</p>
                                <p class="mt-0.5 text-lg font-bold text-rose-700">{{ number_format($sc['missing'] ?? 0, 0, ',', '.') }}</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 rounded-lg border border-indigo-200/80 bg-white p-3 text-xs">
                            <div>
                                <p class="text-slate-500">Total Nominal Sebelum Sinkronisasi</p>
                                <p class="mt-0.5 text-sm font-semibold text-slate-900">{{ \App\Support\Format::rupiah($beforeNom) }}</p>
                            </div>
                            <div>
                                <p class="text-slate-500">Total Nominal Sesudah Sinkronisasi</p>
                                <p class="mt-0.5 text-sm font-semibold text-indigo-700">{{ \App\Support\Format::rupiah($afterNom) }}</p>
                            </div>
                            <div>
                                <p class="text-slate-500">Selisih Perubahan Nominal</p>
                                <p class="mt-0.5 text-sm font-semibold {{ $deltaNom > 0 ? 'text-emerald-700' : ($deltaNom < 0 ? 'text-rose-700' : 'text-slate-600') }}">
                                    {{ $deltaNom >= 0 ? '+' : '-' }}{{ \App\Support\Format::rupiah(abs($deltaNom)) }}
                                </p>
                            </div>
                        </div>

                        @if (($sc['conflict'] ?? 0) > 0)
                            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                                <p class="font-semibold">
                                    Ditemukan {{ $sc['conflict'] }} transaksi berpotensi konflik (berubah di ARKAS &amp; sudah memiliki edit manual):
                                </p>
                                <p class="mt-0.5 text-amber-800">
                                    Edit manual Anda tidak akan ditimpa. Setelah sinkronisasi dikonfirmasi, Anda dapat menyelesaikan konflik satu per satu di panel Resolusi Konflik.
                                </p>
                            </div>
                        @endif

                        @if (($sc['missing'] ?? 0) > 0)
                            <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-900">
                                <p class="font-semibold">
                                    Ditemukan {{ $sc['missing'] }} transaksi lokal yang tidak ada di file ARKAS terbaru:
                                </p>
                                <p class="mt-0.5 text-rose-800">
                                    Transaksi tetap dipertahankan dengan penanda status <strong>Hilang dari Sumber</strong> dan tidak dihapus otomatis.
                                </p>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Unmapped Warning --}}
                @if ($preview['unmapped_count'] > 0)
                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900">
                        <p class="font-semibold">Terdapat {{ $preview['unmapped_count'] }} baris yang tidak dapat dipetakan:</p>
                        <ul class="mt-1.5 list-disc space-y-0.5 pl-4">
                            @foreach (array_slice($preview['unmapped_samples'], 0, 5) as $bad)
                                <li>
                                    {{ $bad['receipt_number'] ?: ($bad['source_transaction_id'] ?: '-') }} — {{ $bad['description'] }}
                                    (<span class="font-medium">{{ $bad['reason'] }}</span>)
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Sample Mapped Rows Table --}}
                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Sampel Hasil Pemetaan (maksimal 25 baris pertama)
                        </h3>
                        <span class="text-xs text-slate-500">
                            Siap diimpor: <strong class="text-slate-900">{{ $preview['new_count'] }}</strong> transaksi baru
                        </span>
                    </div>

                    @if (empty($preview['sample_rows']))
                        <x-ui.empty-state
                            compact
                            icon="inbox"
                            title="Tidak ada transaksi pengeluaran pada tahun yang dipilih"
                            description="Pilih tahun anggaran lain atau 'Semua Tahun Anggaran' untuk melihat transaksi belanja BKP."
                        />
                    @else
                        <x-ui.table>
                            <x-slot:head>
                                <x-ui.table.th>Tanggal</x-ui.table.th>
                                <x-ui.table.th>No. Bukti</x-ui.table.th>
                                <x-ui.table.th>Uraian Transaksi</x-ui.table.th>
                                <x-ui.table.th>Toko / Penyedia</x-ui.table.th>
                                <x-ui.table.th>Nota &amp; Status</x-ui.table.th>
                                <x-ui.table.th align="right">Nominal</x-ui.table.th>
                            </x-slot:head>

                            @foreach ($preview['sample_rows'] as $row)
                                <x-ui.table.row>
                                    <x-ui.table.td class="whitespace-nowrap text-xs">
                                        {{ \App\Support\Format::tanggal($row['transaction_date']) }}
                                    </x-ui.table.td>
                                    <x-ui.table.td class="whitespace-nowrap">
                                        <span class="font-medium text-slate-900">{{ $row['receipt_number'] ?: '-' }}</span>
                                        <span class="block text-[11px] text-slate-400">{{ $row['bku_code'] }}</span>
                                    </x-ui.table.td>
                                    <x-ui.table.td>
                                        <p class="max-w-xs truncate font-medium text-slate-800" title="{{ $row['description'] }}">
                                            {{ $row['description'] }}
                                        </p>
                                    </x-ui.table.td>
                                    <x-ui.table.td>
                                        {{ $row['store_name'] ?: '-' }}
                                    </x-ui.table.td>
                                    <x-ui.table.td>
                                        <div class="flex flex-wrap gap-1">
                                            @if ($row['has_nota'])
                                                <x-ui.badge variant="success">Ada Nota</x-ui.badge>
                                            @else
                                                <x-ui.badge variant="warning">Tanpa Nota</x-ui.badge>
                                            @endif

                                            @if ($row['is_duplicate'])
                                                <x-ui.badge variant="neutral">Duplikat (Lewati)</x-ui.badge>
                                            @else
                                                <x-ui.badge variant="primary">Baru</x-ui.badge>
                                            @endif
                                        </div>
                                    </x-ui.table.td>
                                    <x-ui.table.td align="right" numeric class="font-medium text-slate-900">
                                        {{ \App\Support\Format::rupiah($row['amount']) }}
                                    </x-ui.table.td>
                                </x-ui.table.row>
                            @endforeach
                        </x-ui.table>
                    @endif
                </div>

                {{-- Confirm Actions --}}
                <div class="flex flex-col-reverse gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-end">
                    <x-ui.button variant="secondary" icon="x" wire:click="cancelPreview">
                        Batal &amp; Bersihkan File
                    </x-ui.button>

                    <x-ui.button
                        variant="primary"
                        icon="database-zap"
                        wire:click="confirmImport"
                        wire:loading.attr="disabled"
                        wire:target="confirmImport"
                    >
                        <span wire:loading.remove wire:target="confirmImport">
                            {{ ($syncPreview['has_existing_data'] ?? false) ? 'Konfirmasi & Terapkan Sinkronisasi' : 'Konfirmasi & Impor Sekarang' }}
                        </span>
                        <span wire:loading wire:target="confirmImport">
                            {{ ($syncPreview['has_existing_data'] ?? false) ? 'Sedang Menyinkronkan...' : 'Sedang Mengimpor...' }}
                        </span>
                    </x-ui.button>
                </div>
            </div>
        </x-ui.card>
    @endif

    {{-- Conflict Resolution Panel --}}
    @if ($conflictTransactions->isNotEmpty())
        <x-ui.card
            title="Resolusi Konflik Sinkronisasi ({{ $conflictTransactions->count() }})"
            subtitle="Data ARKAS sumber berubah pada transaksi yang juga telah Anda edit manual. Pilih tindakan per transaksi."
        >
            <div class="space-y-4">
                @foreach ($conflictTransactions as $tx)
                    @php
                        $conflict = $tx->sync_conflict_data ?? [];
                        $diffs = $conflict['diffs'] ?? [];
                        $newHeader = $conflict['new_header'] ?? [];
                    @endphp
                    <div wire:key="conflict-{{ $tx->id }}" class="rounded-xl border border-amber-200 bg-amber-50/50 p-4 space-y-3">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-slate-900">{{ $tx->receipt_number ?: 'Tanpa No. Bukti' }}</span>
                                    <x-ui.badge variant="warning">Konflik Sinkronisasi</x-ui.badge>
                                    <span class="text-xs text-slate-500">{{ \App\Support\Format::tanggal($tx->transaction_date) }}</span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-700">
                                    Data lokal saat ini: <strong>{{ $tx->description }}</strong> •
                                    <strong>{{ \App\Support\Format::rupiah($tx->amount) }}</strong>
                                    @if ($tx->penyedia)
                                        • {{ $tx->penyedia->nama }}
                                    @endif
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <x-ui.button
                                    size="xs"
                                    variant="secondary"
                                    icon="shield-check"
                                    wire:click="resolveConflictKeepManual({{ $tx->id }})"
                                >
                                    Pertahankan Edit Manual
                                </x-ui.button>
                                <x-ui.button
                                    size="xs"
                                    variant="primary"
                                    icon="refresh-cw"
                                    wire:click="resolveConflictUseArkas({{ $tx->id }})"
                                    wire:confirm="Timpa edit manual dengan nilai terbaru dari ARKAS?"
                                >
                                    Ambil Nilai Terbaru ARKAS
                                </x-ui.button>
                                <x-ui.button
                                    size="xs"
                                    variant="ghost"
                                    icon="external-link"
                                    href="{{ route('transaksi.show', $tx) }}"
                                >
                                    Tinjau Manual
                                </x-ui.button>
                            </div>
                        </div>

                        @if (! empty($diffs))
                            <div class="overflow-x-auto rounded-lg border border-amber-200 bg-white">
                                <table class="min-w-full divide-y divide-slate-100 text-xs">
                                    <thead class="bg-slate-50 text-slate-500">
                                        <tr>
                                            <th class="px-3 py-2 text-left font-medium">Field Berubah</th>
                                            <th class="px-3 py-2 text-left font-medium">Snapshot ARKAS Sebelumnya</th>
                                            <th class="px-3 py-2 text-left font-medium">Nilai ARKAS Terbaru</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($diffs as $field => $diff)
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
                @endforeach
            </div>
        </x-ui.card>
    @endif

    {{-- Missing In Source Warning Panel --}}
    @if ($missingTransactions->isNotEmpty())
        <x-ui.card
            title="Transaksi Tidak Ditemukan pada ARKAS Terbaru ({{ $missingTransactions->count() }})"
            subtitle="Transaksi berikut tetap disimpan di aplikasi (tidak dihapus otomatis) agar arsip dan pekerjaan manual tetap aman."
            :padding="false"
        >
            <x-ui.table class="rounded-none border-0">
                <x-slot:head>
                    <x-ui.table.th>No. Bukti</x-ui.table.th>
                    <x-ui.table.th>Tanggal</x-ui.table.th>
                    <x-ui.table.th>Uraian</x-ui.table.th>
                    <x-ui.table.th align="right">Nominal</x-ui.table.th>
                    <x-ui.table.th align="right">Aksi</x-ui.table.th>
                </x-slot:head>
                @foreach ($missingTransactions as $mtx)
                    <x-ui.table.row wire:key="missing-{{ $mtx->id }}">
                        <x-ui.table.td class="font-medium text-slate-900">
                            {{ $mtx->receipt_number ?: '-' }}
                            <x-ui.badge variant="danger" class="ml-1">Hilang dari Sumber</x-ui.badge>
                        </x-ui.table.td>
                        <x-ui.table.td class="whitespace-nowrap text-xs text-slate-600">
                            {{ \App\Support\Format::tanggal($mtx->transaction_date) }}
                        </x-ui.table.td>
                        <x-ui.table.td class="text-slate-700">{{ $mtx->description }}</x-ui.table.td>
                        <x-ui.table.td align="right" numeric class="font-medium text-slate-900">
                            {{ \App\Support\Format::rupiah($mtx->amount) }}
                        </x-ui.table.td>
                        <x-ui.table.td align="right">
                            <x-ui.button size="xs" variant="secondary" href="{{ route('transaksi.show', $mtx) }}">
                                Tinjau Detail
                            </x-ui.button>
                        </x-ui.table.td>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    @endif

    {{-- Import History Table --}}
    <x-ui.card
        title="Riwayat Impor & Sinkronisasi ARKAS"
        subtitle="Catatan batch impor dan hasil sinkronisasi pada lembaga aktif saat ini."
        :padding="false"
    >
        @if ($batches->isEmpty())
            <div class="p-6">
                <x-ui.empty-state
                    compact
                    icon="history"
                    title="Belum ada riwayat impor"
                    description="Riwayat unggahan dan sinkronisasi database ARKAS untuk lembaga aktif akan tampil di sini."
                />
            </div>
        @else
            <x-ui.table class="rounded-none border-0">
                <x-slot:head>
                    <x-ui.table.th>File Sumber</x-ui.table.th>
                    <x-ui.table.th>Tanggal Impor</x-ui.table.th>
                    <x-ui.table.th>Tahun</x-ui.table.th>
                    <x-ui.table.th align="right">Record</x-ui.table.th>
                    <x-ui.table.th>Status</x-ui.table.th>
                    <x-ui.table.th>Hasil Sinkronisasi</x-ui.table.th>
                </x-slot:head>

                @foreach ($batches as $batch)
                    @php
                        $sum = $batch->sync_summary ?? [];
                    @endphp
                    <x-ui.table.row wire:key="batch-{{ $batch->id }}">
                        <x-ui.table.td>
                            <p class="font-medium text-slate-900">{{ $batch->original_filename }}</p>
                            <p class="font-mono text-[11px] text-slate-400">{{ Str::limit($batch->source_hash, 16, '') }}</p>
                        </x-ui.table.td>
                        <x-ui.table.td class="whitespace-nowrap text-xs text-slate-600">
                            {{ \App\Support\Format::tanggal($batch->imported_at) }}
                            <span class="block text-[11px] text-slate-400">{{ $batch->imported_at?->timezone('Asia/Jakarta')->format('H:i') }} WIB</span>
                        </x-ui.table.td>
                        <x-ui.table.td>
                            {{ $batch->academic_year ?: 'Semua Tahun' }}
                        </x-ui.table.td>
                        <x-ui.table.td align="right" numeric class="font-medium text-slate-900">
                            {{ number_format($batch->total_records, 0, ',', '.') }}
                        </x-ui.table.td>
                        <x-ui.table.td>
                            <x-ui.badge variant="{{ $batch->status === 'completed' ? 'success' : 'warning' }}" dot>
                                {{ $batch->status === 'completed' ? 'Selesai' : ucfirst($batch->status) }}
                            </x-ui.badge>
                        </x-ui.table.td>
                        <x-ui.table.td>
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                <x-ui.badge variant="success">{{ $batch->imported_records }} baru</x-ui.badge>
                                @if ($batch->updated_records > 0)
                                    <x-ui.badge variant="info">{{ $batch->updated_records }} diperbarui</x-ui.badge>
                                @endif
                                @if ($batch->skipped_records > 0)
                                    <x-ui.badge variant="neutral">{{ $batch->skipped_records }} tetap</x-ui.badge>
                                @endif
                                @if ($batch->conflict_records > 0)
                                    <x-ui.badge variant="warning">{{ $batch->conflict_records }} konflik</x-ui.badge>
                                @endif
                                @if ($batch->missing_records > 0)
                                    <x-ui.badge variant="danger">{{ $batch->missing_records }} hilang</x-ui.badge>
                                @endif
                            </div>
                            @if (isset($sum['after_total_amount']))
                                <p class="mt-1 text-[11px] text-slate-500">
                                    Nominal: {{ \App\Support\Format::rupiah($sum['before_total_amount'] ?? 0) }} → {{ \App\Support\Format::rupiah($sum['after_total_amount']) }}
                                </p>
                            @endif
                        </x-ui.table.td>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>

            @if ($batches->hasPages())
                <div class="border-t border-slate-100 px-5 py-3">
                    {{ $batches->links() }}
                </div>
            @endif
        @endif
    </x-ui.card>
</div>
