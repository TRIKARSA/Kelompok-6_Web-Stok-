<x-guest-layout>
    <div x-data="{ pemulihan: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <h1 class="text-lg font-semibold text-slate-900">Verifikasi dua langkah</h1>

        <p class="mt-1 mb-4 text-sm text-slate-600" x-show="!pemulihan">
            Masukkan kode 6 digit dari aplikasi authenticator Anda.
        </p>
        <p class="mt-1 mb-4 text-sm text-slate-600" x-show="pemulihan" x-cloak>
            Masukkan salah satu kode pemulihan Anda. Setiap kode hanya berlaku sekali.
        </p>

        <form method="POST" action="{{ route('two-factor.login') }}">
            @csrf

            <div x-show="!pemulihan">
                <x-input-label for="code" value="Kode autentikasi" />
                <x-text-input id="code" class="block mt-1 w-full" type="text" name="code"
                    inputmode="numeric" autocomplete="one-time-code" autofocus />
                <x-input-error :messages="$errors->get('code')" class="mt-2" />
            </div>

            <div x-show="pemulihan" x-cloak>
                <x-input-label for="recovery_code" value="Kode pemulihan" />
                <x-text-input id="recovery_code" class="block mt-1 w-full" type="text" name="recovery_code"
                    autocomplete="off" x-bind:disabled="!pemulihan" />
                <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 mt-4">
                <button type="button" class="text-sm underline text-slate-600 hover:text-slate-900"
                    x-on:click="pemulihan = !pemulihan"
                    x-text="pemulihan ? 'Pakai kode authenticator' : 'Pakai kode pemulihan'"></button>

                <x-primary-button>Verifikasi</x-primary-button>
            </div>
        </form>

        <div class="mt-5 text-center">
            <a href="{{ route('login') }}" class="text-sm text-slate-500 hover:text-emerald-600">Batal dan kembali ke login</a>
        </div>
    </div>
</x-guest-layout>
