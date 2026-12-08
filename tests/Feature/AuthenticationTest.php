<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(RouteServiceProvider::HOME);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_curl_cannot_post_login(): void
    {
        $user = User::factory()->create();

        $this->withHeaders(['User-Agent' => 'curl/8.5.0'])
            ->post('/login', [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertForbidden();

        $this->assertGuest();
    }

    public function test_headless_chrome_cannot_post_login(): void
    {
        $user = User::factory()->create();

        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36'])
            ->post('/login', [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertForbidden();

        $this->assertGuest();
    }

    public function test_a_blocked_ip_cannot_open_the_app(): void
    {
        config(['security.blocked_ips' => ['127.0.0.1']]);

        $this->get('/login')->assertForbidden();
    }

    public function test_a_suspended_user_cannot_sign_in(): void
    {
        $user = User::factory()->create(['status' => 'suspended']);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
    }
}
