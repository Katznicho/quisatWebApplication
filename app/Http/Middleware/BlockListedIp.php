<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockListedIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $blocked = array_filter(config('security.blocked_ips', []));

        if ($blocked === []) {
            return $next($request);
        }

        foreach ($this->candidateIps($request) as $ip) {
            if (in_array($ip, $blocked, true)) {
                abort(403, 'Access denied.');
            }
        }

        return $next($request);
    }

    /**
     * @return list<string>
     */
    private function candidateIps(Request $request): array
    {
        $ips = array_merge([$request->ip()], $request->ips());

        return array_values(array_unique(array_filter($ips)));
    }
}
