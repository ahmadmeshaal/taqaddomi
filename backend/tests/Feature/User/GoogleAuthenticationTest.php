<?php

namespace Tests\Feature\User;

use App\Models\Account\User;
use App\Services\Account\AccountAccess;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Tests\Concerns\UserBrowser;
use Tests\TestCase;

class GoogleAuthenticationTest extends TestCase
{
    use RefreshDatabase, UserBrowser;

    private array $googleProfile = [];

    private bool $googleMocked = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['REMOTE_ADDR' => '10.40.'.random_int(1, 254).'.'.random_int(1, 254)]);
        config(['services.google' => ['client_id' => 'test-client', 'client_secret' => 'test-only', 'redirect' => 'https://api.example.test/api/v1/user/auth/google/callback'],
            'user_auth.frontend_url' => 'https://app.example.test']);
    }

    private function google(array $changes = []): void
    {
        $this->googleProfile = array_replace(['sub' => 'google-subject-1', 'email' => 'google.user@gmail.com', 'email_verified' => true, 'name' => 'Google User'], $changes);
        if ($this->googleMocked) {
            return;
        }
        $this->googleMocked = true;
        Socialite::shouldReceive('buildProvider')->andReturnUsing(function ($class, $config) {
            return (new GoogleProvider(app('request'), $config['client_id'], $config['client_secret'], $config['redirect']))
                ->setHttpClient(new Client(['handler' => HandlerStack::create(new MockHandler([
                    new Response(200, [], json_encode(['access_token' => 'test-access-token', 'token_type' => 'Bearer'])),
                    new Response(200, [], json_encode($this->googleProfile)),
                ]))]));
        });
    }

    private function begin(array &$jar, array $data = []): string
    {
        $response = $this->browser($jar, 'POST', '/api/v1/user/auth/google/redirect', $data + ['intent' => 'login'])->assertOk();
        parse_str(parse_url($response->json('data.url'), PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertNotEmpty($query['code_challenge']);

        return $query['state'];
    }

    private function finishOAuth(array &$jar, string $state)
    {
        return $this->browser($jar, 'GET', '/api/v1/user/auth/google/callback?'.http_build_query(['state' => $state, 'code' => 'test-code']));
    }

    public function test_state_pkce_completion_age_privacy_and_google_only_login(): void
    {
        $this->google();
        $jar = [];
        $state = $this->begin($jar);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/google/complete');
        $this->browser($jar, 'GET', '/api/v1/user/auth/google/pending')->assertOk()->assertJsonMissingPath('data.subject');
        $data = ['full_name' => 'Google User', 'username' => 'google.user', 'date_of_birth' => now()->subYears(12)->toDateString()];
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/complete', $data)->assertUnprocessable()->assertJsonValidationErrors('date_of_birth');
        $data['date_of_birth'] = now()->subYears(13)->toDateString();
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/complete', $data)->assertOk();
        $user = User::firstOrFail();
        $this->assertNull($user->password);
        $this->assertSame('private', $user->account_visibility);
        $this->assertNotNull($user->email_verified_at);
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertOk()->assertJsonMissingPath('data.date_of_birth');
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/complete', $data)->assertForbidden();
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/disconnect', ['current_password' => 'anything'])->assertConflict();
        $this->browser($jar, 'POST', '/api/v1/user/auth/logout')->assertOk();
        $this->browser($jar, 'POST', '/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertUnprocessable();
        $state = $this->begin($jar);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/app');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_state_expired_state_and_replay_fail_closed(): void
    {
        $this->google();
        $jar = [];
        $state = $this->begin($jar);
        $this->finishOAuth($jar, 'wrong-state')->assertRedirect('https://app.example.test/google/error');
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/google/error');
        $this->assertDatabaseCount('users', 0);
        $state = $this->begin($jar);
        $this->travel(11)->minutes();
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/google/error');
        $this->browser($jar, 'GET', '/api/v1/user/auth/google/pending')->assertStatus(410);
    }

    public function test_email_collision_never_automatically_links_accounts_or_follows_return_url(): void
    {
        User::factory()->create(['email' => 'google.user@gmail.com']);
        $this->google();
        $jar = [];
        $state = $this->begin($jar, ['return_url' => 'https://evil.example']);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/google/error');
        $this->assertDatabaseCount('user_identities', 0);
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
    }

    public function test_explicit_link_requires_password_and_stable_subject_controls_later_login(): void
    {
        $this->google();
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        $jar = [];
        $this->browser($jar, 'POST', '/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/redirect', ['intent' => 'link', 'current_password' => 'wrong'])->assertUnprocessable();
        $state = $this->begin($jar, ['intent' => 'link', 'current_password' => 'Safe!Password123']);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/account/security?google=connected');
        $this->browser($jar, 'GET', '/api/v1/user/auth/google/connection')->assertOk()->assertExactJson(['data' => ['connected' => true, 'has_password' => true]]);
        $this->browser($jar, 'POST', '/api/v1/user/auth/logout')->assertOk();
        $this->google(['email' => 'different@gmail.com']);
        $state = $this->begin($jar);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/app');
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertJsonPath('data.id', $user->id)->assertJsonPath('data.email', $user->email);
    }

    public function test_untrusted_third_party_mailbox_does_not_become_platform_verified(): void
    {
        $this->google(['email' => 'user@third-party.example']);
        $jar = [];
        $state = $this->begin($jar);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/google/complete');
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/complete', ['full_name' => 'Example User', 'username' => 'third.party', 'date_of_birth' => '2000-01-01'])->assertOk();
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertOk()->assertJsonPath('data.email_verified', false);
    }

    public function test_link_conflict_and_disconnect_revoke_other_sessions(): void
    {
        $this->google();
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        $jar = $other = [];
        foreach ([&$jar, &$other] as &$cookies) {
            $this->browser($cookies, 'POST', '/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123', 'remember' => true])->assertOk();
        }
        unset($cookies);
        $state = $this->begin($jar, ['intent' => 'link', 'current_password' => 'Safe!Password123']);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/account/security?google=connected');
        $state = $this->begin($jar, ['intent' => 'link', 'current_password' => 'Safe!Password123']);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/google/error');
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/disconnect', ['current_password' => 'wrong'])->assertUnprocessable();
        $this->travel(61)->seconds();
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/disconnect', ['current_password' => 'Safe!Password123'])->assertOk();
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertOk();
        $this->browser($other, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->assertDatabaseCount('user_identities', 0);
    }

    public function test_missing_configuration_and_unverified_provider_claims_fail_safely(): void
    {
        $jar = [];
        config(['services.google.client_id' => null]);
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/redirect', ['intent' => 'login'])->assertStatus(503);
        config(['services.google.client_id' => 'test-client']);
        $this->google(['email_verified' => false]);
        $state = $this->begin($jar);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/google/error');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_completion_rechecks_unique_fields_and_pending_expiry(): void
    {
        $this->google();
        $jar = [];
        $state = $this->begin($jar);
        $this->finishOAuth($jar, $state);
        User::factory()->create(['username' => 'taken.user']);
        $data = ['full_name' => 'Google User', 'username' => 'taken.user', 'date_of_birth' => '2000-01-01'];
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/complete', $data)->assertUnprocessable()->assertJsonValidationErrors('username');
        User::factory()->create(['email' => 'google.user@gmail.com']);
        $data['username'] = 'new.user';
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/complete', $data)->assertConflict();
        $this->travel(11)->minutes();
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/complete', $data)->assertStatus(410);
        $this->assertDatabaseCount('user_identities', 0);
    }

    public function test_google_start_requires_csrf_and_callback_cancellation_is_safe(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->google();
        $jar = [];
        $this->browser($jar, 'POST', '/api/v1/user/auth/google/redirect', ['intent' => 'login'])->assertStatus(419);
        $token = $this->browser($jar, 'GET', '/api/v1/user/auth/csrf-token')->assertOk()->json('data.csrf_token');
        $state = $this->begin($jar, ['_token' => $token]);
        $this->browser($jar, 'GET', '/api/v1/user/auth/google/callback?'.http_build_query(['state' => $state, 'error' => 'access_denied']))
            ->assertRedirect('https://app.example.test/google/error');
        $this->browser($jar, 'GET', '/api/v1/user/auth/google/pending')->assertStatus(410);
    }

    public function test_link_cannot_take_another_identity_or_survive_password_invalidation(): void
    {
        $this->google();
        $owner = User::factory()->create();
        DB::table('user_identities')->insert(['user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => 'google-subject-1']);
        $user = User::factory()->create(['password' => 'Safe!Password123']);
        $jar = [];
        $this->browser($jar, 'POST', '/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $state = $this->begin($jar, ['intent' => 'link', 'current_password' => 'Safe!Password123']);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/google/error');
        $this->assertDatabaseHas('user_identities', ['user_id' => $owner->id, 'provider_user_id' => 'google-subject-1']);
        $state = $this->begin($jar, ['intent' => 'link', 'current_password' => 'Safe!Password123']);
        DB::transaction(fn () => app(AccountAccess::class)->invalidateLocked(User::lockForUpdate()->findOrFail($user->id)));
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/google/error');
        $this->assertSame(0, $user->identities()->count());
    }

    public function test_google_only_sensitive_proof_is_subject_bound_and_single_use(): void
    {
        Queue::fake();
        $this->google();
        $user = User::factory()->create(['password' => null]);
        DB::table('user_identities')->insert(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-subject-1']);
        $jar = [];
        $state = $this->begin($jar);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/app');
        $state = $this->begin($jar, ['intent' => 'prove']);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/app/settings?identity=confirmed');
        $this->browser($jar, 'POST', '/api/v1/user/me/exports', ['selection' => ['account']])->assertAccepted();
        $this->browser($jar, 'POST', '/api/v1/user/me/exports', ['selection' => ['account']])->assertUnprocessable();
    }

    public function test_google_only_recovery_requires_explicit_confirmation_and_does_not_log_in(): void
    {
        Notification::fake();
        $this->google();
        $user = User::factory()->create(['password' => null, 'account_status' => 'deactivated', 'deactivated_at' => now()]);
        DB::table('user_identities')->insert(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-subject-1']);
        $jar = [];
        $state = $this->begin($jar, ['intent' => 'recover']);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/account/recover');
        $this->assertSame('deactivated', $user->refresh()->account_status);
        $this->browser($jar, 'POST', '/api/v1/user/lifecycle/restore', ['confirmation' => 'REACTIVATE', 'reviewed_visibility' => true])->assertOk();
        $this->browser($jar, 'GET', '/api/v1/user/auth/me')->assertUnauthorized();
        $this->assertSame('active', $user->refresh()->account_status);
    }

    public function test_sensitive_google_proof_expires_after_five_minutes(): void
    {
        Queue::fake();
        $this->google();
        $user = User::factory()->create(['password' => null]);
        DB::table('user_identities')->insert(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'google-subject-1']);
        $jar = [];
        $state = $this->begin($jar);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/app');
        $state = $this->begin($jar, ['intent' => 'prove']);
        $this->finishOAuth($jar, $state)->assertRedirect('https://app.example.test/app/settings?identity=confirmed');
        $this->travel(5)->minutes();
        $this->browser($jar, 'POST', '/api/v1/user/me/exports', ['selection' => ['account']])->assertUnprocessable();
    }
}
