<div class="rounded-2xl border border-slate-200/90 bg-white p-6 shadow-xs sm:p-8 space-y-6">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-lg font-bold text-slate-900">Registrasi Lembaga via Database ARKAS</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Unggah file <strong>arkas.db</strong> / <strong>.sqlite</strong> sekolah Anda untuk mendaftarkan lembaga, akun login ARKAS, dan transaksi awal sekaligus.
            </p>
        </div>

        <a href="{{ route('login') }}" class="shrink-0 text-xs font-semibold text-indigo-600 hover:underline">
            Sudah punya akun? Masuk
        </a>
    </div>

    @if ($errorMessage)
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
            <div class="flex items-start gap-2.5">
                <x-ui.icon name="alert-circle" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
                <div>
                    <p class="font-semibold">Pembacaan / Registrasi ARKAS Gagal</p>
                    <p class="mt-0.5">{{ $errorMessage }}</p>
                </div>
            </div>
        </div>
    @endif

    @if (! $preview)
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

                    const chunkSize = 1024 * 1024;
                    const totalChunks = Math.max(1, Math.ceil(file.size / chunkSize));
                    const uploadId = (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
                        const r = Math.random() * 16 | 0;
                        return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
                    }));
                    const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';

                    this.uploading = true;
                    this.progress = 0;
                    this.statusText = 'Mengunggah dan memvalidasi database ARKAS...';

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

                            const res = await fetch(@js(route('register.upload-chunk')), {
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

                        this.statusText = 'Membaca identitas sekolah & akun pengguna ARKAS...';
                        await $wire.prepareStagedUpload(
                            finalPayload.token,
                            finalPayload.original_name,
                            Boolean(finalPayload.decrypted)
                        );
                    } catch (err) {
                        this.localError = err?.message || 'Terjadi kesalahan saat mengunggah database.';
                    } finally {
                        this.uploading = false;
                        if (this.$refs.regFileInput) {
                            this.$refs.regFileInput.value = '';
                        }
                    }
                }
            }"
            class="space-y-4"
        >
            <div
                x-on:dragover.prevent="dragOver = true"
                x-on:dragleave.prevent="dragOver = false"
                x-on:drop.prevent="dragOver = false; handleFiles($event.dataTransfer.files)"
                :class="dragOver ? 'border-indigo-400 bg-indigo-50/40' : 'border-slate-200 bg-slate-50/60'"
                class="flex flex-col items-center justify-center rounded-xl border-2 border-dashed px-6 py-10 text-center transition-colors"
            >
                <div class="flex h-12 w-12 items-center justify-center rounded-full bg-white text-indigo-600 shadow-xs ring-1 ring-slate-200">
                    <x-ui.icon name="database" class="h-6 w-6" />
                </div>
                <p class="mt-3 text-sm font-semibold text-slate-900">Pilih atau seret file database ARKAS (arkas.db)</p>
                <p class="mt-1 text-xs text-slate-500">
                    Mendukung file SQLite standar maupun terenkripsi SQLCipher ARKAS (read-only, maksimal 150 MB).
                </p>

                <label class="mt-4 inline-flex cursor-pointer items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-indigo-700">
                    <x-ui.icon name="upload" class="h-4 w-4" />
                    <span>Pilih File arkas.db</span>
                    <input
                        x-ref="regFileInput"
                        type="file"
                        accept=".db,.sqlite,.sqlite3"
                        x-on:change="handleFiles($event.target.files)"
                        class="hidden"
                    >
                </label>
            </div>

            <div x-show="uploading" x-cloak class="rounded-lg border border-indigo-200 bg-indigo-50 p-3 text-xs text-indigo-900">
                <div class="mb-1.5 flex items-center justify-between font-medium">
                    <span x-text="statusText"></span>
                    <span x-text="progress + '%'"></span>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full bg-indigo-200">
                    <div class="h-full bg-indigo-600 transition-all duration-150" :style="'width: ' + progress + '%'"></div>
                </div>
            </div>

            <div x-show="localError" x-cloak class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800" x-text="localError"></div>
        </div>
    @else
        {{-- Already Registered Alert --}}
        @if ($alreadyRegistered)
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950 space-y-3">
                <div class="flex items-start gap-2.5">
                    <x-ui.icon name="alert-triangle" class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                    <div>
                        <p class="text-sm font-bold text-amber-950">Sudah Terdaftar</p>
                        <p class="mt-0.5 text-amber-900">{{ $registeredReason }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2">
                    <x-ui.button variant="secondary" size="sm" icon="x" wire:click="cancelPreview">
                        Ganti File Database
                    </x-ui.button>
                    <x-ui.button
                        href="{{ route('login', ['email' => $existingEmails[0] ?? ($arkasUsers[0]['email'] ?? '')]) }}"
                        variant="primary"
                        size="sm"
                        icon="log-in"
                    >
                        Login Sekarang
                    </x-ui.button>
                </div>
            </div>
        @elseif ($claimingExistingInstitution)
            <div class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-xs text-sky-950">
                <div class="flex items-start gap-2.5">
                    <x-ui.icon name="info" class="mt-0.5 h-4 w-4 shrink-0 text-sky-600" />
                    <div>
                        <p class="font-semibold">Lembaga Sudah Ada, Akun Login Belum Diaktifkan</p>
                        <p class="mt-0.5 text-sky-900">
                            Data lembaga <strong>{{ $preview['school']['nama'] ?? '-' }}</strong> sudah ada sebelumnya, namun belum memiliki akun login.
                            Klik <strong>Daftar &amp; Impor Data ARKAS</strong> untuk mengaktifkan akun ARKAS Anda dan menyinkronkan data terbaru tanpa menghapus pekerjaan manual.
                        </p>
                    </div>
                </div>
            </div>
        @endif

        {{-- School Identity & Detected ARKAS Accounts --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-xs space-y-1.5">
                <p class="font-semibold uppercase tracking-wider text-slate-500">Identitas Sekolah</p>
                <p class="text-sm font-bold text-slate-900">{{ $preview['school']['nama'] ?? 'Sekolah ARKAS' }}</p>
                <p class="text-slate-600">NPSN: <strong>{{ $preview['school']['npsn'] ?? '-' }}</strong></p>
                <p class="text-slate-600">{{ $preview['school']['alamat'] ?? '-' }}</p>
                <p class="text-slate-500">Kepsek: {{ $preview['school']['kepsek'] ?? '-' }}</p>
                <p class="text-slate-500">Bendahara: {{ $preview['school']['bendahara'] ?? '-' }}</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-xs space-y-2">
                <p class="font-semibold uppercase tracking-wider text-slate-500">Akun Login dari arkas.db</p>
                @if (empty($arkasUsers))
                    <p class="text-rose-700">Tidak ditemukan akun aktif pada tabel pengguna di database ini.</p>
                @else
                    <ul class="space-y-1.5">
                        @foreach ($arkasUsers as $u)
                            <li class="rounded-lg border border-slate-200 bg-white px-3 py-2">
                                <p class="font-semibold text-slate-900">{{ $u['nama'] }}</p>
                                <p class="text-indigo-700">{{ $u['email'] }}</p>
                            </li>
                        @endforeach
                    </ul>
                    <p class="text-[11px] text-slate-500">
                        Password login mengikuti password akun ARKAS pada file database tersebut.
                    </p>
                @endif
            </div>
        </div>

        {{-- Year Filter & Import Preview Summary --}}
        <div class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 p-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700">Tahun Anggaran Impor Awal</label>
                <select
                    wire:model.live="selectedYear"
                    class="block h-9 w-full rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800"
                >
                    <option value="all">Semua Tahun Anggaran</option>
                    @foreach ($preview['years'] as $yearInfo)
                        <option value="{{ $yearInfo['tahun_anggaran'] }}">
                            Tahun {{ $yearInfo['tahun_anggaran'] }} ({{ $yearInfo['tx_count'] }} transaksi)
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3.5 py-2.5 text-xs">
                <div>
                    <p class="text-slate-500">Siap Diimpor</p>
                    <p class="text-base font-bold text-slate-900">{{ $preview['total_transactions'] }} transaksi</p>
                </div>
                <div class="text-right">
                    <p class="text-slate-500">Total Belanja</p>
                    <p class="text-sm font-semibold text-indigo-700">{{ \App\Support\Format::rupiah($preview['total_amount']) }}</p>
                </div>
            </div>
        </div>

        @if (! $alreadyRegistered)
            <div class="flex flex-col-reverse gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-end">
                <x-ui.button variant="secondary" icon="x" wire:click="cancelPreview">
                    Batal
                </x-ui.button>
                <x-ui.button
                    variant="primary"
                    icon="user-plus"
                    wire:click="confirmRegister"
                    :disabled="empty($arkasUsers)"
                    wire:loading.attr="disabled"
                    wire:target="confirmRegister"
                >
                    <span wire:loading.remove wire:target="confirmRegister">Daftar &amp; Impor Data ARKAS</span>
                    <span wire:loading wire:target="confirmRegister">Mendaftarkan &amp; Mengimpor...</span>
                </x-ui.button>
            </div>
        @endif
    @endif
</div>
