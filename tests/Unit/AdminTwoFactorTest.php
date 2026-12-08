<?php

namespace Tests\Unit;

use App\Http\Middleware\BlockBotAuth;
use App\Http\Middleware\RequireTwoFactorSetup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AdminTwoFactorTest extends TestCase
{
    public function test_platform_admins_must_use_two_factor_and_may_impersonate(): void
    {
        $admin = new User(['business_id' => 1]);
        $admin->setRelation('role', null);

        $this->assertTrue($admin->mustUseTwoFactor());
        $this->assertTrue($admin->canImpersonate());
        $this->assertFalse($admin->canBeImpersonated());
    }

    public function test_school_admins_must_use_two_factor_but_cannot_impersonate(): void
    {
        $admin = new User(['business_id' => 17]);
        $admin->setRelation('role', new Role(['name' => 'Admin']));

        $this->assertTrue($admin->mustUseTwoFactor());
        $this->assertFalse($admin->canImpersonate());
        $this->assertTrue($admin->canBeImpersonated());
    }

    public function test_school_staff_are_not_forced_into_two_factor(): void
    {
        $staff = new User(['business_id' => 17]);
        $staff->setRelation('role', new Role(['name' => 'Staff']));

        $this->assertFalse($staff->mustUseTwoFactor());
        $this->assertFalse($staff->canImpersonate());
        $this->assertTrue($staff->canBeImpersonated());
    }

    public function test_platform_admin_without_two_factor_is_sent_to_profile(): void
    {
        $admin = new User(['business_id' => 1, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null]);
        $admin->setRelation('role', null);

        $request = Request::create('/dashboard', 'GET');
        $request->setUserResolver(fn () => $admin);

        $response = (new RequireTwoFactorSetup)->handle($request, fn () => new Response('ok'));

        $this->assertTrue($response->isRedirect());
        $this->assertSame(route('profile.show'), $response->headers->get('Location'));
    }

    public function test_curl_cannot_post_api_auth_login(): void
    {
        $request = Request::create('/api/v1/auth/login', 'POST', [], [], [], [
            'HTTP_USER_AGENT' => 'curl/8.5.0',
        ]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        (new BlockBotAuth)->handle($request, fn () => new Response('ok'));
    }

    public function test_passwordless_chat_test_routes_are_gone(): void
    {
        $uris = collect(Route::getRoutes())->map(fn ($route) => $route->uri());

        $this->assertFalse($uris->contains('chat-test'));
        $this->assertFalse($uris->contains('chat-demo'));
        $this->assertFalse($uris->contains('chat-test-main'));
    }
}
