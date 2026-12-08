<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTwoFactorSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->mustUseTwoFactor()) {
            return $next($request);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $next($request);
        }

        if ($this->isExempt($request)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'message' => 'Enable two-factor authentication in Settings before continuing as an administrator.',
                'two_factor_setup_required' => true,
            ], 403);
        }

        return redirect()
            ->route('profile.show')
            ->with('status', 'two-factor-required');
    }

    private function isExempt(Request $request): bool
    {
        return $request->routeIs(
            'profile.show',
            'logout',
            'password.confirm',
            'password.confirmation',
            'verification.notice',
            'verification.verify',
            'verification.send',
            'quisat.verification.verify',
        ) || $request->is(
            'logout',
            'livewire/*',
            'user/*',
            'email/*',
            'api/v1/auth/logout',
        );
    }
}
