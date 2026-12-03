<div class="mx-auto max-w-md rounded-2xl border border-slate-200/90 bg-white p-6 shadow-xs sm:p-8">
    <div class="mb-6">
        <h2 class="text-lg font-bold text-slate-900">Masuk ke Aplikasi</h2>
        <p class="mt-1 text-xs text-slate-500">
            Gunakan email dan password akun pengguna yang terdaftar di database <strong>arkas.db</strong> sekolah Anda.
        </p>
    </div>

    @if ($statusMessage)
        <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs text-emerald-900">
            <div class="flex items-start gap-2">
                <x-ui.icon name="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                <p>{{ $statusMessage }}</p>
            </div>
        </div>
    @endif

    <form wire:submit="login" class="space-y-4">
        <div>
            <label for="login-email" class="mb-1.5 block text-xs font-medium text-slate-700">Email Akun ARKAS</label>
            <input
                id="login-email"
                type="email"
                wire:model="email"
                autocomplete="username"
                placeholder="contoh: operator@sekolah.sch.id"
                class="block h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
            >
            @error('email')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="login-password" class="mb-1.5 block text-xs font-medium text-slate-700">Password ARKAS</label>
            <input
                id="login-password"
                type="password"
                wire:model="password"
                autocomplete="current-password"
                placeholder="Masukkan password akun ARKAS"
                class="block h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20"
            >
            @error('password')
                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-between pt-1">
            <label class="inline-flex items-center gap-2 text-xs text-slate-600">
                <input
                    type="checkbox"
                    wire:model="remember"
                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                >
                <span>Ingat sesi login</span>
            </label>
        </div>

        <x-ui.button
            type="submit"
            variant="primary"
            icon="log-in"
            class="w-full justify-center"
            wire:loading.attr="disabled"
            wire:target="login"
        >
            <span wire:loading.remove wire:target="login">Masuk ke Dashboard</span>
            <span wire:loading wire:target="login">Memverifikasi Akun...</span>
        </x-ui.button>
    </form>

    <div class="mt-6 border-t border-slate-100 pt-5 text-center text-xs text-slate-600">
        Sekolah belum terdaftar di aplikasi?
        <a href="{{ route('register') }}" class="font-semibold text-indigo-600 hover:text-indigo-700 hover:underline">
            Registrasi via Upload arkas.db
        </a>
    </div>
</div>
