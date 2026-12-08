<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockBotAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $this->isAuthAttempt($request)) {
            return $next($request);
        }

        if ($this->isBotUserAgent((string) $request->userAgent())) {
            abort(403, 'Access denied.');
        }

        return $next($request);
    }

    private function isAuthAttempt(Request $request): bool
    {
        return $request->is(
            'login',
            'register',
            'forgot-password',
            'reset-password',
            'two-factor-challenge',
            'business/register',
            'api/v1/login',
            'api/v1/auth/login',
            'api/v1/auth/*',
            'api/v1/parent-login',
            'api/v1/parent-register',
            'api/v1/forgot-password',
            'api/v1/reset-password',
            'api/v1/parent-forgot-password',
            'api/v1/parent-reset-password',
            'api/v1/attendant/auth/login',
            'api/v1/attendant/auth/request-otp',
            'api/v1/attendant/auth/verify-otp',
        );
    }

    private function isBotUserAgent(string $userAgent): bool
    {
        if ($userAgent === '') {
            return true;
        }

        return (bool) preg_match(
            '/curl\/|wget\/|python-requests|libwww-perl|Go-http-client|HeadlessChrome|HeadlessSafari/i',
            $userAgent
        );
    }
}
