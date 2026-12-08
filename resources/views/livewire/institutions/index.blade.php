<div class="space-y-6">
    {{-- Top Bar Actions & Active Institution Info --}}
    <div class="flex flex-col gap-4 rounded-xl border border-slate-200/80 bg-white p-5 shadow-xs sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-start gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600">
                <x-ui.icon name="building-2" class="h-5 w-5" />
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <p class="text-xs font-medium text-slate-500">Lembaga Aktif Saat Ini</p>
                    @if ($activeInstitution)
                        <x-ui.badge variant="success" dot>Aktif</x-ui.badge>
                    @else
                        <x-ui.badge variant="neutral">Belum Dipilih</x-ui.badge>
                    @endif
                </div>
                <p class="mt-0.5 text-sm font-semibold text-slate-900">
                    {{ $activeInstitution ? $activeInstitution->name : 'Belum ada lembaga aktif — tambahkan lembaga pertama Anda.' }}
                </p>
                @if ($activeInstitution)
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ $activeInstitution->npsn ? 'NPSN '.$activeInstitution->npsn : 'Tanpa NPSN' }}
                        @if ($activeInstitution->education_level)
                            • Jenjang {{ $activeInstitution->education_level }}
                        @endif
                        @if ($activeInstitution->principal_name)
                            • Kepala Sekolah: {{ $activeInstitution->principal_name }}
                        @endif
                    </p>
                @endif
            </div>
        </div>

        @if ($canManageMultipleInstitutions)
            <div class="shrink-0">
                <x-ui.button variant="primary" icon="plus" wire:click="openCreateModal">
                    Tambah Lembaga
                </x-ui.button>
            </div>
        @endif
    </div>

    {{-- Tabs Lembaga & Data ARKAS --}}
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200">
        <div class="flex items-center gap-1" role="tablist" aria-label="Tab Lembaga">
            <button
                type="button"
                role="tab"
                aria-selected="{{ $tab === 'profil' ? 'true' : 'false' }}"
                wire:click="switchTab('profil')"
                @class([
                    'inline-flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium transition-colors',
                    'border-indigo-600 text-indigo-600' => $tab === 'profil',
                    'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700' => $tab !== 'profil',
                ])
            >
                <x-ui.icon name="building-2" class="h-4 w-4" />
                <span>Profil &amp; Konfigurasi Lembaga</span>
            </button>

            <button
                type="button"
                role="tab"
                aria-selected="{{ $tab === 'arkas' ? 'true' : 'false' }}"
                wire:click="switchTab('arkas')"
                @class([
                    'inline-flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium transition-colors',
                    'border-indigo-600 text-indigo-600' => $tab === 'arkas',
                    'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700' => $tab !== 'arkas',
                ])
            >
                <x-ui.icon :name="($activeInstitution?->isManualMode() ?? false) ? 'file-spreadsheet' : 'database'" class="h-4 w-4" />
                <span>{{ ($activeInstitution?->isManualMode() ?? false) ? 'Impor Data Excel' : 'Data & Sinkronisasi ARKAS' }}</span>
            </button>
        </div>
    </div>

    @if ($tab === 'arkas')
        @if ($activeInstitution?->isManualMode())
            <livewire:manual.excel-import />
        @else
            <livewire:arkas.import-index />
        @endif
    @else
    {{-- Pengaturan Halaman Publikasi Transparansi --}}
    @if ($activeInstitution)
        <x-ui.card
            title="Halaman Publikasi Transparansi Publik"
            subtitle="Secara default halaman ini nonaktif. Aktifkan hanya saat ingin membuka akses baca laporan ke publik tanpa login."
        >
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($isPublicEnabled && $activeInstitution->public_slug)
                        <x-ui.badge variant="success" dot>Publik Aktif</x-ui.badge>
                        <a
                            href="{{ route('publikasi.show', ['slug' => $activeInstitution->public_slug]) }}"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                        >
                            <x-ui.icon name="external-link" class="h-3.5 w-3.5" />
                            Buka Halaman Publik
                        </a>
                    @else
                        <x-ui.badge variant="neutral">Nonaktif (Privat)</x-ui.badge>
                    @endif

                    <button
                        type="button"
                        wire:click="togglePublicPublication"
                        @class([
                            'inline-flex items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-xs font-semibold text-white transition',
                            'bg-rose-600 hover:bg-rose-700' => $isPublicEnabled,
                            'bg-emerald-600 hover:bg-emerald-700' => ! $isPublicEnabled,
                        ])
                    >
                        <x-ui.icon :name="$isPublicEnabled ? 'eye-off' : 'globe'" class="h-3.5 w-3.5" />
                        {{ $isPublicEnabled ? 'Matikan Publikasi' : 'Aktifkan Publikasi' }}
                    </button>
                </div>
            </x-slot:actions>

            <form wire:submit="savePublicSettings" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="flex-1">
                    <label for="publicSlug" class="block text-xs font-semibold text-slate-700">
                        Alamat URL Publik Sekolah
                    </label>
                    <div class="mt-1 flex rounded-lg border border-slate-300 bg-white shadow-xs focus-within:border-indigo-500 focus-within:ring-1 focus-within:ring-indigo-500">
                        <span class="inline-flex items-center border-r border-slate-200 bg-slate-50 px-3 text-xs text-slate-500">
                            {{ url('/') }}/
                        </span>
                        <input
                            id="publicSlug"
                            type="text"
                            wire:model="publicSlug"
                            placeholder="nama-sekolah"
                            class="block w-full rounded-r-lg border-0 bg-transparent px-3 py-2 text-xs font-medium text-slate-900 focus:ring-0"
                        />
                    </div>
                    @error('publicSlug')
                        <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center gap-2">
                    <x-ui.button type="submit" variant="secondary" size="sm" icon="save">
                        Simpan URL
                    </x-ui.button>
                    @if ($isPublicEnabled && $activeInstitution->public_slug)
                        <button
                            type="button"
                            x-data="{ copied: false }"
                            x-on:click="navigator.clipboard?.writeText(@js(route('publikasi.show', ['slug' => $activeInstitution->public_slug]))); copied = true; setTimeout(() => copied = false, 2000)"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <x-ui.icon name="copy" class="h-3.5 w-3.5" />
                            <span x-text="copied ? 'Tersalin!' : 'Salin Link'">Salin Link</span>
                        </button>
                    @endif
                </div>
            </form>
        </x-ui.card>
    @endif

    {{-- Filter & Data Table --}}
    <x-ui.card :padding="false">
        <x-slot:header>
            <div class="flex w-full flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">
                        {{ $canManageMultipleInstitutions ? 'Daftar Lembaga' : 'Profil Lembaga Anda' }}
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        {{ $canManageMultipleInstitutions
                            ? 'Setiap lembaga memiliki data transaksi, master toko, dan pengaturan dokumen terpisah.'
                            : 'Akun Anda terhubung eksklusif ke lembaga berikut. Data lembaga lain tidak ditampilkan.' }}
                    </p>
                </div>

                @if ($canManageMultipleInstitutions)
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div class="w-full sm:w-56">
                            <x-ui.input
                                wire:model.live.debounce.300ms="search"
                                placeholder="Cari nama atau NPSN..."
                                icon="search"
                            />
                        </div>
                        <div class="w-full sm:w-44">
                            <x-ui.select
                                wire:model.live="filterLevel"
                                placeholder="Semua Jenjang"
                                :options="$educationLevels"
                            />
                        </div>
                    </div>
                @endif
            </div>
        </x-slot:header>

        @if ($institutions->isEmpty())
            <div class="p-6">
                @if ($search !== '' || $filterLevel !== '')
                    <x-ui.empty-state
                        icon="search-x"
                        title="Tidak ada lembaga ditemukan"
                        description="Tidak ada lembaga yang sesuai dengan kata kunci atau filter jenjang yang dipilih."
                    >
                        <x-slot:action>
                            <x-ui.button variant="secondary" icon="rotate-ccw" wire:click="resetFilters">
                                Reset Filter
                            </x-ui.button>
                        </x-slot:action>
                    </x-ui.empty-state>
                @else
                    <x-ui.empty-state
                        icon="building-2"
                        title="Belum ada lembaga terdaftar"
                        description="Tambahkan data sekolah atau lembaga untuk mulai mengelola konfigurasi dokumen dan impor data ARKAS."
                    >
                        <x-slot:action>
                            <x-ui.button variant="primary" icon="plus" wire:click="openCreateModal">
                                Tambah Lembaga Pertama
                            </x-ui.button>
                        </x-slot:action>
                    </x-ui.empty-state>
                @endif
            </div>
        @else
            <x-ui.table class="rounded-none border-0">
                <x-slot:head>
                    <x-ui.table.th>Lembaga</x-ui.table.th>
                    <x-ui.table.th>NPSN &amp; Jenjang</x-ui.table.th>
                    <x-ui.table.th>Penanggung Jawab</x-ui.table.th>
                    <x-ui.table.th>Dokumen &amp; Data</x-ui.table.th>
                    <x-ui.table.th align="right">Aksi</x-ui.table.th>
                </x-slot:head>

                @foreach ($institutions as $institution)
                    @php
                        $isActive = $institution->id === $activeInstitutionId;
                    @endphp
                    <x-ui.table.row wire:key="institution-{{ $institution->id }}">
                        <x-ui.table.td>
                            <div class="flex items-start gap-2.5">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="font-medium text-slate-900">{{ $institution->name }}</span>
                                        @if ($isActive)
                                            <x-ui.badge variant="success" dot>Aktif</x-ui.badge>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        {{ $institution->address ?: 'Alamat belum diisi' }}
                                    </p>
                                    @if ($institution->phone || $institution->email)
                                        <p class="mt-0.5 text-[11px] text-slate-400">
                                            {{ collect([$institution->phone, $institution->email])->filter()->implode(' • ') }}
                                        </p>
                                    @endif
                                </div>
                            </div>
                        </x-ui.table.td>

                        <x-ui.table.td>
                            <p class="font-medium text-slate-800 tabular-nums">{{ $institution->npsn ?: '-' }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">{{ $institution->education_level ?: 'Belum diatur' }}</p>
                        </x-ui.table.td>

                        <x-ui.table.td>
                            <div class="space-y-0.5 text-xs">
                                <p class="text-slate-700">
                                    <span class="text-slate-400">KS:</span>
                                    {{ $institution->principal_name ?: '-' }}
                                </p>
                                <p class="text-slate-700">
                                    <span class="text-slate-400">Bendahara:</span>
                                    {{ $institution->treasurer_name ?: '-' }}
                                </p>
                            </div>
                        </x-ui.table.td>

                        <x-ui.table.td>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <x-ui.badge variant="neutral">
                                    {{ $institution->setting?->paper_size ?? 'A4' }} • {{ ucfirst($institution->setting?->paper_orientation ?? 'portrait') }}
                                </x-ui.badge>
                                <x-ui.badge variant="info">
                                    {{ $institution->transactions_count }} transaksi
                                </x-ui.badge>
                            </div>
                        </x-ui.table.td>

                        <x-ui.table.td align="right">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                @if ($canManageMultipleInstitutions)
                                    @unless ($isActive)
                                        <x-ui.button
                                            variant="secondary"
                                            size="xs"
                                            icon="check-circle"
                                            wire:click="activate({{ $institution->id }})"
                                        >
                                            Aktifkan
                                        </x-ui.button>
                                    @endunless
                                @endif

                                <x-ui.button
                                    variant="ghost"
                                    size="xs"
                                    icon="file-cog"
                                    wire:click="openSettingModal({{ $institution->id }})"
                                    title="Pengaturan Dokumen"
                                >
                                    Dokumen
                                </x-ui.button>

                                <x-ui.button
                                    variant="ghost"
                                    size="xs"
                                    icon="pencil"
                                    wire:click="openEditModal({{ $institution->id }})"
                                >
                                    Edit
                                </x-ui.button>

                                @if ($canManageMultipleInstitutions)
                                    <x-ui.button
                                        variant="ghost"
                                        size="xs"
                                        icon="trash-2"
                                        class="text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                        wire:click="confirmDelete({{ $institution->id }})"
                                    >
                                        Hapus
                                    </x-ui.button>
                                @endif
                            </div>
                        </x-ui.table.td>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>

            @if ($institutions->hasPages())
                <div class="border-t border-slate-100 px-5 py-3">
                    {{ $institutions->links() }}
                </div>
            @endif
        @endif
    </x-ui.card>

    {{-- Modal Tambah / Edit Lembaga --}}
    <x-ui.modal
        wire:model="showFormModal"
        :title="($editingId || ! $canManageMultipleInstitutions) ? 'Edit Data Lembaga' : 'Tambah Lembaga Baru'"
        subtitle="Lengkapi identitas sekolah/lembaga serta nama Kepala Sekolah dan Bendahara untuk tanda tangan dokumen."
        maxWidth="2xl"
    >
        <form wire:submit="save" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-ui.input
                        wire:model="name"
                        name="name"
                        label="Nama Lembaga / Sekolah"
                        placeholder="Contoh: SD Negeri 1 Uman Agung"
                        required
                    />
                </div>

                <x-ui.input
                    wire:model="npsn"
                    name="npsn"
                    label="NPSN"
                    placeholder="8 digit NPSN"
                />

                <x-ui.select
                    wire:model="education_level"
                    name="education_level"
                    label="Jenjang Pendidikan"
                    placeholder="Pilih jenjang"
                    :options="$educationLevels"
                />

                <x-ui.select
                    wire:model="institution_category"
                    name="institution_category"
                    label="Kategori Lembaga"
                    placeholder="Pilih kategori"
                    :options="\App\Models\Institution::CATEGORY_OPTIONS"
                />

                <x-ui.input
                    wire:model="leader_title"
                    name="leader_title"
                    label="Sebutan Jabatan Pimpinan (Cetakan)"
                    placeholder="Kepala Sekolah / Ketua Panitia / Pimpinan"
                    required
                />

                <x-ui.input
                    wire:model="phone"
                    name="phone"
                    label="Nomor Telepon"
                    placeholder="08xx / (0725) ..."
                />

                <x-ui.input
                    wire:model="email"
                    name="email"
                    type="email"
                    label="Email Sekolah"
                    placeholder="sekolah@contoh.sch.id"
                />

                <div class="sm:col-span-2">
                    <label for="input-address" class="mb-1.5 block text-xs font-medium text-slate-700">Alamat Lengkap</label>
                    <textarea
                        id="input-address"
                        wire:model="address"
                        rows="2"
                        placeholder="Jalan, kampung/kelurahan, kecamatan, kabupaten"
                        class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 focus:outline-none"
                    ></textarea>
                    @error('address')
                        <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="border-t border-slate-100 pt-4">
                <p class="mb-3 text-xs font-semibold uppercase tracking-wider text-slate-500">Penanggung Jawab Dokumen</p>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.input
                        wire:model="principal_name"
                        name="principal_name"
                        label="Nama Kepala Sekolah"
                        placeholder="Nama lengkap & gelar"
                    />
                    <x-ui.input
                        wire:model="principal_nip"
                        name="principal_nip"
                        label="NIP Kepala Sekolah"
                        placeholder="19xxxxxxxxxxxxxx"
                    />
                    <x-ui.input
                        wire:model="treasurer_name"
                        name="treasurer_name"
                        label="Nama Bendahara"
                        placeholder="Nama lengkap & gelar"
                    />
                    <x-ui.input
                        wire:model="treasurer_nip"
                        name="treasurer_nip"
                        label="NIP Bendahara"
                        placeholder="19xxxxxxxxxxxxxx"
                    />
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                <x-ui.button variant="secondary" x-on:click="open = false">
                    Batal
                </x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="save">
                    {{ $editingId ? 'Simpan Perubahan' : 'Simpan Lembaga' }}
                </x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    {{-- Modal Pengaturan Dokumen Lembaga --}}
    <x-ui.modal
        wire:model="showSettingModal"
        title="Pengaturan Dokumen Lembaga"
        :subtitle="$settingInstitutionName"
        maxWidth="lg"
    >
        <form wire:submit="saveSettings" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-ui.select
                    wire:model="paper_size"
                    name="paper_size"
                    label="Ukuran Kertas"
                    :options="['A4' => 'A4 (210 × 297 mm)', 'F4' => 'F4 / Folio (215 × 330 mm)', 'Letter' => 'Letter (216 × 279 mm)']"
                    required
                />

                <x-ui.select
                    wire:model="paper_orientation"
                    name="paper_orientation"
                    label="Orientasi Halaman"
                    :options="['portrait' => 'Portrait (Tegak)', 'landscape' => 'Landscape (Mendatar)']"
                    required
                />

                <div class="sm:col-span-2">
                    <x-ui.input
                        wire:model="city"
                        name="city"
                        label="Kota / Tempat Tanggal Dokumen"
                        placeholder="Contoh: Bandar Mataram"
                    />
                </div>

                <div class="sm:col-span-2">
                    <x-ui.input
                        wire:model="footer_text"
                        name="footer_text"
                        label="Catatan Footer Dokumen"
                        placeholder="Opsional, misal: Dokumen BOSP Reguler"
                    />
                </div>
            </div>

            <div class="space-y-2.5 rounded-lg border border-slate-200/80 bg-slate-50/70 p-3.5">
                <label class="flex items-center gap-2.5 text-xs font-medium text-slate-700">
                    <input type="checkbox" wire:model="show_nip" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>Tampilkan NIP Kepala Sekolah dan Bendahara pada tanda tangan</span>
                </label>

                <label class="flex items-center gap-2.5 text-xs font-medium text-slate-700">
                    <input type="checkbox" wire:model="show_stamp" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>Sertakan area stempel lembaga pada dokumen PDF</span>
                </label>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                <x-ui.button variant="secondary" x-on:click="open = false">
                    Batal
                </x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="save">
                    Simpan Pengaturan
                </x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    {{-- Modal Konfirmasi Hapus Lembaga --}}
    <x-ui.modal
        wire:model="showDeleteModal"
        title="Hapus Lembaga"
        maxWidth="md"
    >
        <div class="space-y-3">
            @if ($deletingHasProtectedData)
                <div class="rounded-lg border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-800">
                    <p class="font-semibold">Penghapusan Diblokir (Proteksi Data)</p>
                    <p class="mt-1 leading-relaxed">
                        Lembaga <span class="font-semibold">{{ $deletingName }}</span> masih memiliki
                        <span class="font-semibold">{{ $deletingProtectedTxCount }}</span> transaksi dan
                        <span class="font-semibold">{{ $deletingProtectedBatchCount }}</span> riwayat impor ARKAS sehingga tidak dapat dihapus untuk mencegah kehilangan data.
                    </p>
                </div>
            @else
                <p class="text-sm text-slate-600">
                    Apakah Anda yakin ingin menghapus lembaga <span class="font-semibold text-slate-900">{{ $deletingName }}</span>?
                    Pengaturan dokumen dan template milik lembaga ini juga akan dihapus.
                </p>
            @endif
        </div>

        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">
                Tutup
            </x-ui.button>

            @unless ($deletingHasProtectedData)
                <x-ui.button variant="danger" icon="trash-2" wire:click="delete">
                    Hapus Lembaga
                </x-ui.button>
            @endunless
        </x-slot:footer>
    </x-ui.modal>
    @endif
</div>
