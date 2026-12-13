<?php

namespace Tests\Feature\User;

use App\Http\Middleware\RequireVerifiedUser;
use App\Models\Account\User;
use App\Notifications\UserAuthLink;
use App\Services\Account\UserPassword;
use App\Services\Account\UserRecovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class UserRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function token(User $user): array
    {
        $mail = Notification::sent($user, UserAuthLink::class)->last();
        parse_str(parse_url($mail->url, PHP_URL_FRAGMENT), $parameters);

        return $parameters;
    }

    public function test_verification_is_single_use_and_expires(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null]);
        $service = app(UserRecovery::class);
        $service->sendVerification($user->id);
        $token = $this->token($user);
        $this->postJson('/api/v1/user/auth/verify-email', $token)->assertOk();
        $this->assertNotNull($user->refresh()->email_verified_at);
        $this->postJson('/api/v1/user/auth/verify-email', $token)->assertUnprocessable();
        $other = User::factory()->create(['email_verified_at' => null]);
        $service->sendVerification($other->id);
        $token = $this->token($other);
        $this->travel(25)->hours();
        $this->postJson('/api/v1/user/auth/verify-email', $token)->assertUnprocessable();
    }

    public function test_reset_revokes_sessions_and_remember_tokens_without_login(): void
    {
        Notification::fake();
        Http::fake(['*' => Http::response(str_repeat('A', 35).':0')]);
        $user = User::factory()->create(['remember_token' => 'old-remember']);
        DB::table('sessions')->insert(['id' => 'reset-old-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $service = app(UserRecovery::class);
        $service->forgot($user->email);
        $token = $this->token($user);
        $service->reset($token['email'], $token['token'], 'New!Password123');
        $this->assertNull($user->refresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'reset-old-session']);
        $this->assertSame(2, $user->auth_version);
        $this->assertTrue(app(UserPassword::class)->matches('New!Password123', $user->password));
        $this->assertFalse($service->validReset($token['email'], $token['token']));
        $this->getJson('/api/v1/user/auth/me')->assertUnauthorized();
    }

    public function test_public_request_is_generic_and_cooldown_applies_to_unknown_accounts(): void
    {
        Notification::fake();
        $email = 'unknown-'.bin2hex(random_bytes(4)).'@example.test';
        $this->postJson('/api/v1/user/auth/forgot-password', ['email' => $email])->assertStatus(202)->assertJsonMissingPath('data.token');
        $this->postJson('/api/v1/user/auth/forgot-password', ['email' => $email])->assertStatus(429);
        Notification::assertNothingSent();
    }

    public function test_change_password_rotates_generation_and_preserves_current_login(): void
    {
        Http::fake(['*' => Http::response(str_repeat('A', 35).':0')]);
        $user = User::factory()->create(['password' => 'Old!Password123', 'remember_token' => 'old-remember'])->refresh();
        DB::table('sessions')->insert(['id' => 'other-user-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($user, 'web')->withSession(['user_auth_version' => $user->auth_version]);
        $body = ['current_password' => 'wrong', 'password' => 'New!Password123', 'password_confirmation' => 'New!Password123'];
        $this->postJson('/api/v1/user/auth/change-password', $body)->assertUnprocessable();
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
        $body['current_password'] = 'Old!Password123';
        $response = $this->postJson('/api/v1/user/auth/change-password', $body)->assertOk();
        $this->assertSame(2, $user->refresh()->auth_version);
        $this->assertNull($user->remember_token);
        $this->assertTrue(app(UserPassword::class)->matches('New!Password123', $user->password));
        $this->assertFalse(app(UserPassword::class)->matches('Old!Password123', $user->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-user-session']);
        $cookies = [config('session.cookie') => $response->getCookie(config('session.cookie'), false)->getValue()];
        $this->call('GET', '/api/v1/user/auth/me', [], $cookies, [], ['HTTP_ACCEPT' => 'application/json'])->assertOk();
    }

    public function test_reminders_mark_success_and_do_not_repeat(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null, 'created_at' => now()->subDays(8)]);
        app(UserRecovery::class)->sendVerification($user->id);
        $this->travel(61)->seconds();
        $this->artisan('users:remind-verification')->assertSuccessful();
        $this->assertNotNull($user->refresh()->verification_reminded_24_at);
        $this->travel(61)->seconds();
        $this->artisan('users:remind-verification')->assertSuccessful();
        $this->assertNotNull($user->refresh()->verification_reminded_7_at);
        Notification::assertSentToTimes($user, UserAuthLink::class, 3);
        $this->artisan('users:remind-verification')->assertSuccessful();
        Notification::assertSentToTimes($user, UserAuthLink::class, 3);
    }

    public function test_reset_expiry_and_unverified_operation_gate(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null])->refresh();
        app(UserRecovery::class)->forgot($user->email);
        $token = $this->token($user);
        $this->travel(61)->minutes();
        $this->assertFalse(app(UserRecovery::class)->validReset($user->email, $token['token']));
        Route::post('/test-user-verified', fn () => response()->json(['ok' => true]))->middleware(['web', 'auth:web', 'user.access', RequireVerifiedUser::class]);
        $this->actingAs($user, 'web')->withSession(['user_auth_version' => $user->auth_version]);
        $this->getJson('/api/v1/user/auth/me')->assertOk();
        $this->postJson('/test-user-verified')->assertForbidden();
    }

    public function test_hourly_and_daily_request_limits_are_account_independent(): void
    {
        $email = 'rate-'.bin2hex(random_bytes(4)).'@example.test';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/user/auth/forgot-password', ['email' => $email])->assertStatus(202);
            $this->travel(61)->seconds();
        }
        $this->postJson('/api/v1/user/auth/forgot-password', ['email' => $email])->assertStatus(429);
        $this->travel(61)->minutes();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/user/auth/forgot-password', ['email' => $email])->assertStatus(202);
            $this->travel(61)->seconds();
        }
        $this->travel(61)->minutes();
        $this->postJson('/api/v1/user/auth/forgot-password', ['email' => $email])->assertStatus(429);
    }

    public function test_log_mailer_is_rejected_without_leaking_tokens(): void
    {
        config(['mail.default' => 'log']);
        $user = User::factory()->create(['email_verified_at' => null])->refresh();
        $this->actingAs($user, 'web')->withSession(['user_auth_version' => 1]);
        $this->postJson('/api/v1/user/auth/verification-resend')->assertStatus(503)->assertJsonMissingPath('data.token');
        $this->assertNull($user->refresh()->verification_token_hash);
        $this->postJson('/api/v1/user/auth/forgot-password', ['email' => $user->email])->assertStatus(202)->assertJsonMissingPath('data.token');
    }

    public function test_reset_endpoint_enforces_policy_and_rejects_consumed_tokens(): void
    {
        Notification::fake();
        Http::fake(['*' => Http::response(str_repeat('A', 35).':0')]);
        $user = User::factory()->create();
        app(UserRecovery::class)->forgot($user->email);
        $token = $this->token($user);
        $this->postJson('/api/v1/user/auth/reset-password', $token + ['password' => 'weak', 'password_confirmation' => 'weak'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $body = $token + ['password' => 'New!Password123', 'password_confirmation' => 'New!Password123'];
        $this->postJson('/api/v1/user/auth/reset-password', $body)->assertOk();
        $this->postJson('/api/v1/user/auth/reset-password', $body)->assertUnprocessable();
        $this->getJson('/api/v1/user/auth/me')->assertUnauthorized();
    }
}
