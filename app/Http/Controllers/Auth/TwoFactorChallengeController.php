<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function create(TwoFactorService $twoFactor): View|RedirectResponse
    {
        if (! $twoFactor->pendingUser()) {
            return redirect()->route('login')->withErrors([
                'email' => 'Sesi verifikasi berakhir. Silakan login kembali.',
            ]);
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $request->validate([
            'code' => ['nullable', 'string'],
            'recovery_code' => ['nullable', 'string'],
        ]);

        $user = $twoFactor->pendingUser();

        if (! $user) {
            return redirect()->route('login')->withErrors([
                'email' => 'Sesi verifikasi berakhir. Silakan login kembali.',
            ]);
        }

        $key = 'two-factor:'.$user->getKey().'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $twoFactor->clearChallenge();

            return redirect()->route('login')->withErrors([
                'email' => 'Terlalu banyak percobaan kode. Silakan login ulang beberapa saat lagi.',
            ]);
        }

        $pakaiPemulihan = $request->filled('recovery_code');

        $valid = $pakaiPemulihan
            ? $twoFactor->useRecoveryCode($user, (string) $request->input('recovery_code'))
            : $twoFactor->verifyTotp($user, (string) $request->input('code', ''));

        if (! $valid) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages([
                $pakaiPemulihan ? 'recovery_code' : 'code' => 'Kode tidak valid.',
            ]);
        }

        RateLimiter::clear($key);

        $remember = (bool) session(TwoFactorService::SESSION_REMEMBER, false);
        $twoFactor->clearChallenge();

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
