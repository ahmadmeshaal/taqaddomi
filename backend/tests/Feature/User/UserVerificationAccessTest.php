<?php

namespace Tests\Feature\User;

use App\Http\Middleware\RequireVerifiedUser;
use App\Models\Account\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserVerificationAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function verificationStates(): array
    {
        return ['unverified' => [false], 'verified' => [true]];
    }

    public function test_unauthenticated_api_requests_without_json_accept_header_return_401(): void
    {
        $this->get('/api/v1/user/auth/me')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->get('/api/v1/user/auth/sessions')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    #[DataProvider('verificationStates')]
    public function test_verification_is_a_feature_gate_not_an_authenticated_platform_gate(bool $verified): void
    {
        $user = User::factory()->create(['email_verified_at' => $verified ? now() : null])->refresh();
        $this->actingAs($user, 'web')->withSession(['user_auth_version' => $user->auth_version]);
        $this->getJson('/api/v1/user/auth/me')->assertOk()->assertJsonPath('data.email_verified', $verified);
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
        $this->getJson('/api/v1/user/auth/verification-status')->assertOk()->assertJsonPath('data.verified', $verified);
        // Validation rather than 403 proves account-security access without changing a password.
        $this->postJson('/api/v1/user/auth/change-password', [])->assertUnprocessable();

        // Test-only routes exercise middleware boundaries, not unimplemented user features.
        Route::middleware(['web', 'auth:web', 'user.access'])->group(function () {
            Route::get('/test-user-private-access', fn () => response()->noContent());
            foreach (['publish', 'comment', 'message'] as $operation) {
                Route::post('/test-user-operation/'.$operation, fn () => response()->noContent())->middleware(RequireVerifiedUser::class);
            }
        });
        $this->getJson('/test-user-private-access')->assertNoContent();
        foreach (['publish', 'comment', 'message'] as $operation) {
            $this->postJson('/test-user-operation/'.$operation)->assertStatus($verified ? 204 : 403);
        }
    }

    public function test_unverified_access_still_requires_authentication_and_current_account_generation(): void
    {
        $this->getJson('/api/v1/user/auth/me')->assertUnauthorized();
        $user = User::factory()->create(['email_verified_at' => null, 'auth_version' => 3])->refresh();
        $this->actingAs($user, 'web')->withSession(['user_auth_version' => 2]);
        $this->getJson('/api/v1/user/auth/me')->assertForbidden();
        $this->actingAs($user, 'web')->withSession(['user_auth_version' => 3])->getJson('/api/v1/user/auth/me')->assertOk();
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
        $user->forceFill(['account_status' => 'banned'])->save();
        $this->getJson('/api/v1/user/auth/me')->assertForbidden();
    }
}
