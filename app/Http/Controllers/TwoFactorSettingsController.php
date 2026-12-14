<?php

namespace App\Http\Controllers;

use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TwoFactorSettingsController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    /** Mulai aktivasi: buat rahasia baru, menunggu konfirmasi kode. */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return back();
        }

        $this->twoFactor->startSetup($user);

        return back()->with('status', 'two-factor-setup');
    }

    /** Konfirmasi dengan kode dari aplikasi authenticator. */
    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('twoFactorConfirm', [
            'code' => ['required', 'string'],
        ]);

        $codes = $this->twoFactor->confirmSetup($request->user(), $data['code']);

        if ($codes === null) {
            return back()->withErrors(['code' => 'Kode tidak valid.'], 'twoFactorConfirm');
        }

        return back()->with('status', 'two-factor-enabled')->with('recovery_codes', $codes);
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactorPassword', [
            'password' => ['required', 'current_password'],
        ]);

        abort_unless($request->user()->hasTwoFactorEnabled(), 404);

        return back()
            ->with('status', 'two-factor-recovery')
            ->with('recovery_codes', $this->twoFactor->regenerateRecoveryCodes($request->user()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactorPassword', [
            'password' => ['required', 'current_password'],
        ]);

        $this->twoFactor->disable($request->user());

        return back()->with('status', 'two-factor-disabled');
    }
}
