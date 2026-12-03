<div class="space-y-6">
    {{-- Success Banner: Backup Created --}}
    @if ($lastBackupResult)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-900">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-2.5">
                    <x-ui.icon name="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                    <div>
                        <p class="text-sm font-semibold">Backup Lengkap Berhasil Dibuat</p>
                        <p class="mt-0.5 text-emerald-800">
                            File <span class="font-medium">{{ $lastBackupResult['filename'] }}</span>
                            ({{ number_format(($lastBackupResult['size'] ?? 0) / 1024, 1, ',', '.') }} KB) siap diunduh.
                        </p>
                    </div>
                </div>
                <x-ui.button
                    href="{{ route('backup.download', ['filename' => $lastBackupResult['filename']]) }}"
                    variant="primary"
                    size="sm"
                    icon="download"
                >
                    Unduh Backup ZIP
                </x-ui.button>
            </div>
        </div>
    @endif

    {{-- Success Banner: Restore Completed & Verified --}}
    @if ($lastRestoreResult)
        @php
            $vs = $lastRestoreResult['verified_summary'] ?? [];
            $pre = $lastRestoreResult['pre_restore_backup'] ?? null;
        @endphp
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-900 space-y-2">
            <div class="flex items-start gap-2.5">
                <x-ui.icon name="shield-check" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                <div class="flex-1">
                    <p class="text-sm font-semibold">Restore Data &amp; File Terverifikasi Berhasil</p>
                    <p class="mt-0.5 text-emerald-800">
                        Integritas SQLite <strong>OK</strong>.
                        Dipulihkan: <strong>{{ $vs['institutions'] ?? 0 }}</strong> lembaga,
                        <strong>{{ $vs['transactions'] ?? 0 }}</strong> transaksi,
                        <strong>{{ $vs['penyedia'] ?? 0 }}</strong> penyedia,
                        <strong>{{ $vs['document_templates'] ?? 0 }}</strong> template,
                        <strong>{{ $lastRestoreResult['restored_files_count'] ?? 0 }}</strong> file storage.
                    </p>
                    @if ($pre)
                        <p class="mt-1 text-emerald-800">
                            Backup pengaman sebelum restore tersimpan sebagai:
                            <a href="{{ route('backup.download', ['filename' => $pre['filename']]) }}" class="font-semibold underline">
                                {{ $pre['filename'] }}
                            </a>
                        </p>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Error Banner --}}
    @if ($errorMessage)
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-900">
            <div class="flex items-start gap-2.5">
                <x-ui.icon name="alert-circle" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
                <div>
                    <p class="font-semibold">Terjadi Kesalahan</p>
                    <p class="mt-0.5">{{ $errorMessage }}</p>
                </div>
            </div>
        </div>
    @endif

    {{-- Main Split Grid: Create Backup & Upload Restore --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Create Backup Card --}}
        <x-ui.card
            title="Buat Backup Lengkap (ZIP)"
            subtitle="Mencadangkan database SQLite (snapshot konsisten), foto transaksi, kop sekolah, stempel, tanda tangan, template, file generate, dan konfigurasi."
        >
            <div class="space-y-4">
                <div class="rounded-lg border border-slate-200/80 bg-slate-50/70 p-3.5 text-xs text-slate-600 space-y-1.5">
                    <p class="font-semibold text-slate-800">Cakupan Arsip Backup:</p>
                    <ul class="grid grid-cols-1 gap-1 sm:grid-cols-2">
                        <li class="flex items-center gap-1.5"><x-ui.icon name="check" class="h-3.5 w-3.5 text-emerald-600" /> Database SQLite (`VACUUM INTO`)</li>
                        <li class="flex items-center gap-1.5"><x-ui.icon name="check" class="h-3.5 w-3.5 text-emerald-600" /> Kop, Stempel &amp; Tanda Tangan</li>
                        <li class="flex items-center gap-1.5"><x-ui.icon name="check" class="h-3.5 w-3.5 text-emerald-600" /> Foto Transaksi &amp; Lampiran</li>
                        <li class="flex items-center gap-1.5"><x-ui.icon name="check" class="h-3.5 w-3.5 text-emerald-600" /> Template Dokumen &amp; DOCX</li>
                        <li class="flex items-center gap-1.5"><x-ui.icon name="check" class="h-3.5 w-3.5 text-emerald-600" /> Hasil Generate PDF &amp; ZIP</li>
                        <li class="flex items-center gap-1.5"><x-ui.icon name="check" class="h-3.5 w-3.5 text-emerald-600" /> Manifest &amp; Checksum SHA-256</li>
                    </ul>
                </div>

                <div class="flex items-center justify-end">
                    <x-ui.button
                        variant="primary"
                        icon="archive"
                        wire:click="createBackup"
                        wire:loading.attr="disabled"
                        wire:target="createBackup"
                    >
                        <span wire:loading.remove wire:target="createBackup">Buat Backup ZIP Sekarang</span>
                        <span wire:loading wire:target="createBackup">Membuat Snapshot &amp; ZIP...</span>
                    </x-ui.button>
                </div>
            </div>
        </x-ui.card>

        {{-- Upload Restore ZIP Card --}}
        <x-ui.card
            title="Restore dari Backup (.zip)"
            subtitle="Unggah arsip backup ZIP untuk diperiksa validitas & checksum-nya sebelum memulihkan data."
        >
            <div class="space-y-4">
                <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50/70 px-4 py-6 text-center transition hover:border-indigo-400 hover:bg-indigo-50/30">
                    <x-ui.icon name="upload-cloud" class="h-7 w-7 text-indigo-600" />
                    <span class="mt-2 text-xs font-semibold text-slate-800">Pilih File Backup (.zip)</span>
                    <span class="mt-0.5 text-[11px] text-slate-500">Maksimal 512 MB • Data aktif aman jika validasi gagal</span>
                    <input
                        type="file"
                        accept=".zip,application/zip"
                        wire:model="backupUpload"
                        class="hidden"
                    >
                </label>

                <div wire:loading wire:target="backupUpload" class="flex items-center gap-2 text-xs text-indigo-700">
                    <span class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent"></span>
                    Mengunggah dan memvalidasi arsip backup serta integritas SQLite...
                </div>

                @error('backupUpload')
                    <p class="text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>
        </x-ui.card>
    </div>

    {{-- Restore Preview & Confirmation --}}
    @if ($restorePreview)
        @php
            $ps = $restorePreview['summary'] ?? [];
            $pc = $restorePreview['categories'] ?? [];
        @endphp
        <x-ui.card
            title="Pratinjau & Konfirmasi Restore: {{ $stagedOriginalName }}"
            subtitle="Semua checksum SHA-256 dan PRAGMA integrity_check SQLite telah lolos verifikasi."
        >
            <div class="space-y-4">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <p class="text-[11px] text-slate-500">Lembaga</p>
                        <p class="mt-0.5 text-lg font-bold text-slate-900">{{ $ps['institutions'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <p class="text-[11px] text-slate-500">Transaksi</p>
                        <p class="mt-0.5 text-lg font-bold text-slate-900">{{ $ps['transactions'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <p class="text-[11px] text-slate-500">Penyedia</p>
                        <p class="mt-0.5 text-lg font-bold text-slate-900">{{ $ps['penyedia'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <p class="text-[11px] text-slate-500">Template</p>
                        <p class="mt-0.5 text-lg font-bold text-slate-900">{{ $ps['document_templates'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <p class="text-[11px] text-slate-500">File Generate</p>
                        <p class="mt-0.5 text-lg font-bold text-slate-900">{{ $pc['generated_documents'] ?? 0 }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                        <p class="text-[11px] text-slate-500">Foto &amp; Aset</p>
                        <p class="mt-0.5 text-lg font-bold text-slate-900">{{ ($pc['transaction_photos'] ?? 0) + ($pc['institution_assets'] ?? 0) }}</p>
                    </div>
                </div>

                <div class="rounded-lg border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900">
                    <p class="font-semibold">Konfirmasi Keamanan Sebelum Restore:</p>
                    <p class="mt-0.5">
                        Saat Anda menekan <strong>Konfirmasi &amp; Pulihkan Data</strong>, aplikasi akan membuat backup otomatis kondisi saat ini terlebih dahulu
                        (<code class="rounded bg-white/80 px-1 py-0.5">pre-restore-...zip</code>) lalu mengganti database dan file storage dengan isi arsip ini.
                    </p>
                </div>

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-end">
                    <x-ui.button variant="secondary" icon="x" wire:click="cancelRestorePreview">
                        Batal
                    </x-ui.button>
                    <x-ui.button
                        variant="primary"
                        icon="rotate-ccw"
                        wire:click="confirmRestore"
                        wire:confirm="Yakin memulihkan data dari arsip ini? Kondisi saat ini akan dibackup otomatis terlebih dahulu."
                        wire:loading.attr="disabled"
                        wire:target="confirmRestore"
                    >
                        <span wire:loading.remove wire:target="confirmRestore">Konfirmasi &amp; Pulihkan Data</span>
                        <span wire:loading wire:target="confirmRestore">Sedang Memulihkan &amp; Memverifikasi...</span>
                    </x-ui.button>
                </div>
            </div>
        </x-ui.card>
    @endif

    {{-- Saved Local Backups List --}}
    <x-ui.card
        title="Daftar Arsip Backup Tersimpan"
        subtitle="Arsip ZIP yang tersimpan secara lokal di storage aplikasi."
        :padding="false"
    >
        @if (empty($backups))
            <div class="p-6">
                <x-ui.empty-state
                    compact
                    icon="archive"
                    title="Belum ada arsip backup tersimpan"
                    description="Klik 'Buat Backup ZIP Sekarang' untuk membuat cadangan penuh aplikasi."
                />
            </div>
        @else
            <x-ui.table class="rounded-none border-0">
                <x-slot:head>
                    <x-ui.table.th>Nama Arsip</x-ui.table.th>
                    <x-ui.table.th>Waktu Pembuatan</x-ui.table.th>
                    <x-ui.table.th>Ringkasan Data</x-ui.table.th>
                    <x-ui.table.th align="right">Ukuran</x-ui.table.th>
                    <x-ui.table.th align="right">Aksi</x-ui.table.th>
                </x-slot:head>

                @foreach ($backups as $b)
                    <x-ui.table.row wire:key="backup-{{ md5($b['filename']) }}">
                        <x-ui.table.td>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium text-slate-900">{{ $b['filename'] }}</span>
                                @if ($b['is_pre_restore'])
                                    <x-ui.badge variant="info">Auto Pre-Restore</x-ui.badge>
                                @endif
                            </div>
                        </x-ui.table.td>
                        <x-ui.table.td class="whitespace-nowrap text-xs text-slate-600">
                            {{ \Carbon\Carbon::parse($b['created_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                        </x-ui.table.td>
                        <x-ui.table.td class="text-xs text-slate-600">
                            {{ $b['summary']['institutions'] ?? 0 }} lembaga •
                            {{ $b['summary']['transactions'] ?? 0 }} transaksi •
                            {{ $b['summary']['attachments'] ?? 0 }} foto
                        </x-ui.table.td>
                        <x-ui.table.td align="right" numeric class="text-xs font-medium text-slate-700">
                            {{ number_format(($b['size'] ?? 0) / 1024, 1, ',', '.') }} KB
                        </x-ui.table.td>
                        <x-ui.table.td align="right">
                            <div class="inline-flex items-center gap-1.5">
                                <x-ui.button
                                    size="xs"
                                    variant="secondary"
                                    icon="download"
                                    href="{{ route('backup.download', ['filename' => $b['filename']]) }}"
                                >
                                    Unduh
                                </x-ui.button>
                                <x-ui.button
                                    size="xs"
                                    variant="ghost"
                                    icon="rotate-ccw"
                                    wire:click="previewSavedBackup('{{ $b['filename'] }}')"
                                >
                                    Restore
                                </x-ui.button>
                                <x-ui.button
                                    size="xs"
                                    variant="ghost"
                                    icon="trash-2"
                                    wire:click="deleteBackup('{{ $b['filename'] }}')"
                                    wire:confirm="Hapus file backup {{ $b['filename'] }}?"
                                >
                                    Hapus
                                </x-ui.button>
                            </div>
                        </x-ui.table.td>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>
</div>
