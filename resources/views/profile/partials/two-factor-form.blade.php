@php
    $user = auth()->user();
    $status = session('status');
    $kodePemulihan = session('recovery_codes');
    $menunggu = $user->two_factor_secret && ! $user->hasTwoFactorEnabled();
@endphp

<section>
    <header>
        <h2 class="text-lg font-medium text-slate-900">Autentikasi dua faktor</h2>
        <p class="mt-1 text-sm text-slate-600">
            Tambahkan lapisan keamanan: selain password, login meminta kode 6 digit dari aplikasi authenticator
            (Google Authenticator, Authy, Microsoft Authenticator, dsb).
        </p>
    </header>

    @if ($kodePemulihan)
        <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-4">
            <p class="text-sm font-medium text-amber-900">
                Simpan kode pemulihan ini di tempat aman. Kode hanya ditampilkan sekali dan masing-masing hanya berlaku satu kali.
            </p>
            <ul class="mt-2 grid grid-cols-2 gap-1 font-mono text-sm text-slate-900">
                @foreach ($kodePemulihan as $kode)
                    <li>{{ $kode }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($user->hasTwoFactorEnabled())
        <p class="mt-4 text-sm font-medium text-emerald-700">Status: aktif.</p>

        <form method="post" action="{{ route('two-factor.recovery') }}" class="mt-4 space-y-3">
            @csrf
            <x-input-label for="tf_pw_recovery" value="Password (untuk membuat ulang kode pemulihan)" />
            <x-text-input id="tf_pw_recovery" name="password" type="password" class="block w-full" autocomplete="current-password" />
            <x-input-error :messages="$errors->twoFactorPassword->get('password')" class="mt-1" />
            <x-secondary-button type="submit">Buat ulang kode pemulihan</x-secondary-button>
        </form>

        <form method="post" action="{{ route('two-factor.destroy') }}" class="mt-6 space-y-3">
            @csrf
            @method('delete')
            <x-input-label for="tf_pw_disable" value="Password (untuk menonaktifkan)" />
            <x-text-input id="tf_pw_disable" name="password" type="password" class="block w-full" autocomplete="current-password" />
            <x-input-error :messages="$errors->twoFactorPassword->get('password')" class="mt-1" />
            <x-danger-button type="submit">Nonaktifkan</x-danger-button>
        </form>
    @elseif ($menunggu)
        <div class="mt-4 space-y-3 text-sm text-slate-700">
            <p>1. Di aplikasi authenticator, pilih tambah akun lalu masukkan kunci ini secara manual (jenis: berbasis waktu):</p>
            <p class="font-mono text-base break-all rounded bg-slate-100 p-2 select-all">{{ $user->two_factor_secret }}</p>
            <p>
                Atau buka tautan
                <a class="underline text-emerald-700" href="{{ app(\App\Services\TotpService::class)->otpauthUri($user->two_factor_secret, $user->email, config('app.name')) }}">otpauth</a>
                di perangkat yang punya aplikasi authenticator.
            </p>
            <p>2. Masukkan kode 6 digit yang muncul untuk mengonfirmasi:</p>
        </div>

        <form method="post" action="{{ route('two-factor.confirm') }}" class="mt-3 space-y-3">
            @csrf
            <x-text-input name="code" type="text" inputmode="numeric" autocomplete="one-time-code" class="block w-full" />
            <x-input-error :messages="$errors->twoFactorConfirm->get('code')" class="mt-1" />
            <x-primary-button>Konfirmasi dan aktifkan</x-primary-button>
        </form>
    @else
        <form method="post" action="{{ route('two-factor.store') }}" class="mt-4">
            @csrf
            <x-primary-button>Aktifkan autentikasi dua faktor</x-primary-button>
        </form>
    @endif
</section>
