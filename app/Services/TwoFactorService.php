<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class TwoFactorService
{
    public const SESSION_ID = 'two_factor.id';

    public const SESSION_REMEMBER = 'two_factor.remember';

    public const SESSION_EXPIRES = 'two_factor.expires';

    /** Batas waktu menyelesaikan tantangan 2FA setelah password benar (menit). */
    public const CHALLENGE_MINUTES = 10;

    public function __construct(private TotpService $totp) {}

    public function totp(): TotpService
    {
        return $this->totp;
    }

    /**
     * Mulai tahap 2FA: login dibatalkan dulu dan identitas disimpan sementara di session.
     */
    public function beginChallenge(User $user, bool $remember): void
    {
        Auth::guard('web')->logout();

        session()->put([
            self::SESSION_ID => $user->getKey(),
            self::SESSION_REMEMBER => $remember,
            self::SESSION_EXPIRES => now()->addMinutes(self::CHALLENGE_MINUTES)->getTimestamp(),
        ]);
    }

    public function pendingUser(): ?User
    {
        $id = session(self::SESSION_ID);

        if (! $id || (int) session(self::SESSION_EXPIRES, 0) < now()->getTimestamp()) {
            $this->clearChallenge();

            return null;
        }

        return User::find($id);
    }

    public function clearChallenge(): void
    {
        session()->forget([self::SESSION_ID, self::SESSION_REMEMBER, self::SESSION_EXPIRES]);
    }

    public function startSetup(User $user): string
    {
        $secret = $this->totp->generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return $secret;
    }

    /**
     * @return list<string>|null kode pemulihan (teks asli, tampil sekali) bila kode benar.
     */
    public function confirmSetup(User $user, string $code): ?array
    {
        if (! $user->two_factor_secret || $user->hasTwoFactorEnabled()) {
            return null;
        }

        if (! $this->totp->verify($user->two_factor_secret, $code)) {
            return null;
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->regenerateRecoveryCodes($user);
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $plain = [];
        for ($i = 0; $i < 8; $i++) {
            $plain[] = strtolower(Str::random(5).'-'.Str::random(5));
        }

        $user->forceFill([
            'two_factor_recovery_codes' => array_map(fn ($c) => $this->hashCode($c), $plain),
        ])->save();

        return $plain;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    public function verifyTotp(User $user, string $code): bool
    {
        return $user->hasTwoFactorEnabled()
            && $this->totp->verify($user->two_factor_secret, $code);
    }

    /**
     * Memakai kode pemulihan; setiap kode hanya berlaku sekali.
     */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = $this->hashCode(strtolower(trim($code)));
        $codes = $user->two_factor_recovery_codes ?? [];

        foreach ($codes as $i => $stored) {
            if (hash_equals($stored, $hash)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    private function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
