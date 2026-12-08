<?php

namespace App\Services;

use App\Models\User;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

class TwoFactorGuard
{
    public function __construct(private TwoFactorAuthenticationProvider $provider)
    {
    }

    public function validCode(User $user, ?string $code, ?string $recoveryCode = null): bool
    {
        $code = trim((string) $code);
        $recoveryCode = trim((string) $recoveryCode);

        if ($code !== '' && $user->two_factor_secret) {
            if ($this->provider->verify(decrypt($user->two_factor_secret), $code)) {
                return true;
            }
        }

        if ($recoveryCode !== '' && $user->two_factor_recovery_codes) {
            $match = collect($user->recoveryCodes())->first(
                fn ($stored) => hash_equals((string) $stored, $recoveryCode)
            );

            if ($match) {
                $user->replaceRecoveryCode($match);

                return true;
            }
        }

        return false;
    }
}
