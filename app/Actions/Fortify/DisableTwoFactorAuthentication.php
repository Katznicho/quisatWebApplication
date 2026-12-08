<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;

class DisableTwoFactorAuthentication extends FortifyDisableTwoFactorAuthentication
{
    public function __invoke($user)
    {
        if ($user instanceof User
            && $user->mustUseTwoFactor()
            && $user->hasEnabledTwoFactorAuthentication()) {
            throw ValidationException::withMessages([
                'code' => [__('Two-factor authentication cannot be disabled for administrator accounts.')],
            ]);
        }

        parent::__invoke($user);
    }
}
