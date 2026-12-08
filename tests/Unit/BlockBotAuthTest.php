<?php

namespace Tests\Unit;

use App\Http\Middleware\BlockBotAuth;
use App\Http\Middleware\BlockListedIp;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class BlockBotAuthTest extends TestCase
{
    public function test_curl_login_is_forbidden(): void
    {
        $request = Request::create('/login', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => 'curl/8.5.0',
        ]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        (new BlockBotAuth)->handle($request, fn () => new Response('ok'));
    }

    public function test_a_browser_login_is_allowed_through(): void
    {
        $request = Request::create('/login', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36',
        ]);

        $response = (new BlockBotAuth)->handle($request, fn () => new Response('ok'));
        $this->assertSame('ok', $response->getContent());
    }

    public function test_a_blocked_ip_is_forbidden(): void
    {
        config(['security.blocked_ips' => ['154.159.254.191']]);
        $request = Request::create('https://app.quisat.com/login', 'GET', [], [], [], [
            'REMOTE_ADDR' => '154.159.254.191',
        ]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        (new BlockListedIp)->handle($request, fn () => new Response('ok'));
    }
}
