<?php

namespace Tests\Feature\Admin\Auth;

use App\Models\Admin\Admin;
use App\Models\Admin\AdminTwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

abstract class AdminAuthTestCase extends TestCase
{
    use RefreshDatabase;

    protected const ADMIN_COOKIE = 'taqaddomi_admin_session';
    protected const PASSWORD = 'password123';

    protected function createAdminWithTotp(array $attributes = []): array
    {
        $this->freezeTime();
        $secret = (new Google2FA())->generateSecretKey();
        $admin = Admin::factory()->create($attributes + ['password' => Hash::make(self::PASSWORD), 'is_active' => true]);
        $codes = array_map(fn () => bin2hex(random_bytes(10)), range(1, 10));
        AdminTwoFactor::forceCreate([
            'admin_id' => $admin->id,
            'encrypted_secret' => $secret,
            'confirmed_at' => now(),
            'last_used_time_step' => 0,
            'recovery_code_hashes' => array_map(fn ($code) => Hash::make($code), $codes),
        ]);

        return [$admin, $secret, $codes];
    }

    protected function otp(string $secret, int $offset = 0): string
    {
        $totp = new Google2FA();

        return $totp->oathTotp($secret, $totp->getTimestamp() + $offset);
    }

    protected function adminRequest(string $method, string $path, ?TestResponse $session = null, array $data = [], ?array $cookies = null): TestResponse
    {
        $cookies ??= $session ? [self::ADMIN_COOKIE => $session->getCookie(self::ADMIN_COOKIE, false)->getValue()] : [];
        $headers = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        if ($token = $session?->json('data.csrf_token')) {
            $headers['HTTP_X_CSRF_TOKEN'] = $token;
        }

        return $this->call($method, '/api/v1/admin/'.$path, [], $cookies, [], $headers, json_encode($data, JSON_THROW_ON_ERROR));
    }

    protected function beginLogin(Admin $admin): TestResponse
    {
        return $this->adminRequest('POST', 'auth/login', data: ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.two_factor_required', true);
    }

    protected function verifyCode(TestResponse $pending, string $code): TestResponse
    {
        return $this->adminRequest('POST', 'auth/2fa/verify', $pending, ['code' => $code]);
    }

    protected function authenticate(Admin $admin, string $code): TestResponse
    {
        return $this->verifyCode($this->beginLogin($admin), $code)->assertOk()->assertJsonPath('data.authenticated', true);
    }

    protected function reauth(TestResponse $session, string $code, string $password = self::PASSWORD): TestResponse
    {
        return $this->adminRequest('POST', 'auth/reauth', $session, ['password' => $password, 'code' => $code]);
    }

    protected function sessionId(TestResponse $response): string
    {
        $response->assertCookie(self::ADMIN_COOKIE);

        return $response->getCookie(self::ADMIN_COOKIE)->getValue();
    }
}
