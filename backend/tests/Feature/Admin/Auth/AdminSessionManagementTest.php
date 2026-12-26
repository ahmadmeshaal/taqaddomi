<?php

namespace Tests\Feature\Admin\Auth;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

class AdminSessionManagementTest extends AdminAuthTestCase
{
    public function test_listing_has_only_owned_current_generation_sessions_with_safe_metadata(): void
    {
        $this->withServerVariables(['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/140.0']);
        [$admin, , $codes] = $this->createAdminWithTotp();
        [$other, , $otherCodes] = $this->createAdminWithTotp();
        $expired = $this->authenticate($admin, $codes[0]);
        $old = $this->authenticate($admin, $codes[1]);
        $invalid = $this->authenticate($admin, $codes[2]);
        $pending = $this->beginLogin($admin);
        $unrelated = $this->authenticate($other, $otherCodes[0]);
        $current = $this->authenticate($admin, $codes[3]);
        DB::table('admin_sessions')->where('id', $this->sessionId($old))->update(['last_activity' => now()->subMinute()->timestamp]);
        DB::table('admin_sessions')->where('id', $this->sessionId($expired))->update(['expires_at' => now()->subMinute()->toDateTimeString()]);
        DB::table('admin_sessions')->where('id', $this->sessionId($invalid))->update(['auth_version' => 0]);

        $this->adminRequest('GET', 'auth/sessions', $pending)->assertUnauthorized();
        $listing = $this->adminRequest('GET', 'auth/sessions?per_page=1', $current)->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.is_current', true)
            ->assertJsonPath('data.items.0.device', ['browser' => 'Chrome', 'platform' => 'Windows'])
            ->assertJsonPath('data.items.0.authenticated_at', now()->utc()->startOfSecond()->toIso8601String())
            ->assertJsonPath('data.items.0.expires_at', now()->utc()->startOfSecond()->addHours(8)->toIso8601String())
            ->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.pagination.last_page', 2);
        $this->assertTrue($listing->headers->hasCacheControlDirective('no-store'));
        $item = $listing->json('data.items.0');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $item['session_ref']);
        $this->assertSame(['session_ref', 'is_current', 'device', 'ip_address', 'authenticated_at', 'last_active_at', 'expires_at'], array_keys($item));
        foreach ([$expired, $old, $invalid, $pending, $unrelated, $current] as $session) {
            $this->assertStringNotContainsString($this->sessionId($session), $listing->getContent());
        }
        $this->adminRequest('GET', 'auth/sessions?per_page=1&page=2', $current)->assertOk()
            ->assertJsonPath('data.items.0.is_current', false)->assertJsonPath('data.pagination.current_page', 2);
        $this->adminRequest('GET', 'auth/sessions?per_page=101', $current)->assertUnprocessable();
    }

    public function test_individual_revocation_checks_ownership_and_consumes_fresh_proof_only_on_success(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        [$other, , $otherCodes] = $this->createAdminWithTotp();
        $current = $this->authenticate($admin, $codes[0]);
        $target = $this->authenticate($admin, $codes[1]);
        $unrelated = $this->authenticate($other, $otherCodes[0]);
        $targetRef = $this->currentReference($target);
        $unrelatedRef = $this->currentReference($unrelated);
        $currentRef = $this->currentReference($current);

        $this->adminRequest('DELETE', 'auth/sessions/'.$targetRef, $current)->assertForbidden()
            ->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');
        $this->reauth($current, $codes[2])->assertOk();
        $this->adminRequest('DELETE', 'auth/sessions/'.$unrelatedRef, $current)->assertNotFound();
        $this->adminRequest('DELETE', 'auth/sessions/'.str_repeat('0', 64), $current)->assertNotFound();
        $this->adminRequest('DELETE', 'auth/sessions/'.$currentRef, $current)->assertConflict()
            ->assertJsonPath('code', 'CURRENT_SESSION_REVOCATION_NOT_ALLOWED');
        $this->adminRequest('DELETE', 'auth/sessions/'.$targetRef, $current)->assertOk()->assertJsonPath('data.revoked', true);

        $this->adminRequest('GET', 'auth/me', $target)->assertUnauthorized();
        $this->adminRequest('GET', 'auth/me', $current)->assertOk();
        $this->adminRequest('GET', 'auth/me', $unrelated)->assertOk();
        $this->adminRequest('POST', 'auth/sessions/revoke-others', $current)->assertForbidden();
        $this->reauth($current, $codes[3])->assertOk();
        $this->adminRequest('DELETE', 'auth/sessions/'.$targetRef, $current)->assertNotFound();

        $event = $admin->securityEvents()->where('event_type', 'admin_session_revoked')->sole();
        $this->assertSame(['revoked_sessions_count' => 1], $event->metadata);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'target_id' => $admin->id, 'action' => 'admin.session_revoked']);
    }

    public function test_bulk_revocation_survives_in_flight_payload_write_and_preserves_other_accounts(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        [$other, , $otherCodes] = $this->createAdminWithTotp();
        $current = $this->authenticate($admin, $codes[0]);
        $first = $this->authenticate($admin, $codes[1]);
        $second = $this->authenticate($admin, $codes[2]);
        $unrelated = $this->authenticate($other, $otherCodes[0]);
        $regular = $this->get('/', ['Accept' => 'text/html'])->assertRedirect('/login')->getCookie(config('session.cookie'))->getValue();
        $before = $this->adminRequest('GET', 'auth/me', $current)->assertOk()->json('data.session.expires_at');

        $inFlight = null;
        Route::middleware(['web', 'admin.auth'])->get('/api/v1/admin/test/snapshot', function (Request $request) use (&$inFlight) {
            $inFlight = $request;

            return response()->noContent();
        });
        $this->adminRequest('GET', 'test/snapshot', $first)->assertNoContent();
        $this->reauth($current, $codes[3])->assertOk();
        $this->adminRequest('POST', 'auth/sessions/revoke-others', $current)->assertOk()->assertJsonPath('data.revoked_sessions_count', 2);

        $previous = $this->app['request'];
        $this->app->instance('request', $inFlight);
        try {
            $inFlight->session()->save();
            $inFlight->session()->getHandler()->setExists(false);
            $inFlight->session()->save();
        } finally {
            $this->app->instance('request', $previous);
        }

        $this->assertDatabaseHas('admin_sessions', ['id' => $this->sessionId($first), 'payload' => '', 'revoked_at' => now()->timestamp]);
        $this->adminRequest('GET', 'auth/me', $first)->assertUnauthorized();
        $this->adminRequest('GET', 'auth/me', $second)->assertUnauthorized();
        $this->adminRequest('GET', 'auth/me', $current)->assertOk()->assertJsonPath('data.session.expires_at', $before);
        $this->adminRequest('GET', 'auth/me', $unrelated)->assertOk();
        $this->assertDatabaseHas('sessions', ['id' => $regular]);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'admin.other_sessions_revoked']);
        $this->assertSame(['revoked_sessions_count' => 2],
            $admin->securityEvents()->where('event_type', 'admin_other_sessions_revoked')->sole()->metadata);
    }

    public function test_mutations_require_a_valid_csrf_token_before_revoking_or_consuming_proof(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $current = $this->authenticate($admin, $codes[0]);
        $target = $this->authenticate($admin, $codes[1]);
        $this->reauth($current, $codes[2])->assertOk();

        $this->app->bind(ValidateCsrfToken::class, EnforcedAdminCsrfToken::class);
        $this->call('POST', '/api/v1/admin/auth/sessions/revoke-others', cookies: [
            self::ADMIN_COOKIE => $current->getCookie(self::ADMIN_COOKIE, false)->getValue(),
        ], server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'invalid'])
            ->assertStatus(419)->assertJsonPath('code', 'CSRF_TOKEN_MISMATCH');
        $this->adminRequest('GET', 'auth/me', $target)->assertOk();
        $this->adminRequest('POST', 'auth/sessions/revoke-others', $current)->assertOk()->assertJsonPath('data.revoked_sessions_count', 1);
    }

    public function test_legacy_metadata_is_backfilled_and_other_legacy_sessions_are_revoked(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $current = $this->authenticate($admin, $codes[0]);
        $other = $this->authenticate($admin, $codes[1]);
        $sessionIds = [$this->sessionId($current), $this->sessionId($other)];
        DB::table('admin_sessions')->whereIn('id', $sessionIds)->update([
            'session_ref' => null, 'auth_version' => null, 'authenticated_at' => null, 'expires_at' => null,
        ]);

        $this->adminRequest('GET', 'auth/sessions', $current)->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.is_current', true);
        $this->reauth($current, $codes[2])->assertOk();
        $this->adminRequest('POST', 'auth/sessions/revoke-others', $current)->assertOk()->assertJsonPath('data.revoked_sessions_count', 1);
        $this->adminRequest('GET', 'auth/me', $other)->assertUnauthorized();
    }

    public function test_session_mutation_throttling_is_per_administrator(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        [$other, , $otherCodes] = $this->createAdminWithTotp();
        $current = $this->authenticate($admin, $codes[0]);
        $unrelated = $this->authenticate($other, $otherCodes[0]);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->adminRequest('POST', 'auth/sessions/revoke-others', $current)->assertForbidden();
        }

        $this->adminRequest('POST', 'auth/sessions/revoke-others', $current)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->adminRequest('POST', 'auth/sessions/revoke-others', $unrelated)->assertForbidden()
            ->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');
    }

    private function currentReference(TestResponse $session): string
    {
        $items = $this->adminRequest('GET', 'auth/sessions', $session)->assertOk()->json('data.items');

        return collect($items)->firstWhere('is_current', true)['session_ref'];
    }
}

class EnforcedAdminCsrfToken extends ValidateCsrfToken
{
    protected function runningUnitTests()
    {
        return false;
    }
}
