<?php

namespace Tests\Feature\Admin\Dashboard;

use App\Models\Account\User;
use App\Models\Moderation\Report;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Admin\Dashboard\DashboardAnalytics;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class DashboardOverviewTest extends AdminAuthTestCase
{
    public function test_all_routes_use_completed_authentication_and_apply_the_permission_catalog(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $pending = $this->beginLogin($admin);
        $this->adminRequest('GET', 'dashboard/overview', $pending)->assertUnauthorized();
        $this->adminRequest('GET', 'dashboard/overview')->assertUnauthorized();

        $regular = User::factory()->create();
        Route::middleware('web')->get('/test/web-login', function () use ($regular) {
            Auth::guard('web')->login($regular);

            return response()->noContent();
        });
        $cookie = $this->get('/test/web-login')->assertNoContent()->getCookie(config('session.cookie'), false);
        $this->adminRequest('GET', 'dashboard/overview', cookies: [$cookie->getName() => $cookie->getValue()])->assertUnauthorized();

        $ordinary = $this->verifyCode($pending, $codes[0])->assertOk();
        $privileged = $this->authenticate($super, $superCodes[0]);
        $available = ['overview', 'moderation', 'recent-activity', 'attention-required'];
        foreach (array_keys(DashboardAnalytics::MODULE_PERMISSIONS) as $module) {
            $this->adminRequest('GET', 'dashboard/'.$module.'?period=yesterday', $privileged)->assertOk();
            $this->adminRequest('GET', 'dashboard/'.$module.'?period=yesterday', $ordinary)
                ->assertStatus(in_array($module, $available, true) ? 200 : 403);
        }

        $this->adminRequest('GET', 'dashboard/overview?period=yesterday', $ordinary)->assertOk()
            ->assertJsonMissingPath('data.creators')->assertJsonMissingPath('data.ai_usage')
            ->assertJsonMissingPath('data.marketplace')->assertJsonMissingPath('data.subscriptions');
        $super->forceFill(['role' => 'admin'])->save();
        $this->adminRequest('GET', 'dashboard/ai-usage?period=yesterday', $privileged)->assertForbidden();
        $this->adminRequest('GET', 'dashboard/overview?period=yesterday', $privileged)->assertOk()->assertJsonMissingPath('data.ai_usage');
    }

    public function test_overview_reads_database_and_empty_counts_are_numeric(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $codes[0]);
        $this->adminRequest('GET', 'dashboard/overview', $session)->assertOk()
            ->assertJsonPath('data.users.total', 0)->assertJsonPath('data.progress.wapm.current_week', 0)
            ->assertJsonPath('data.progress.total_trackers', 0)->assertJsonPath('data.engagement.published_posts', 0)
            ->assertJsonPath('data.moderation.pending_reports', 0);

        $past = now()->subDay();
        $first = User::factory()->create(['email_verified_at' => $past, 'created_at' => $past]);
        User::factory()->create(['account_status' => 'suspended', 'email_verified_at' => null, 'created_at' => $past]);
        $archived = Tracker::factory()->create(['user_id' => $first->id, 'archived_at' => $past, 'created_at' => $past]);
        Tracker::factory()->habit()->create(['user_id' => $first->id, 'created_at' => $past]);
        Entry::factory()->create(['tracker_id' => $archived->id, 'created_at' => $past, 'content' => 'private-entry-sentinel']);
        Report::factory()->create(['reporter_id' => $first->id, 'reportable_id' => $first->id,
            'priority' => 'urgent', 'description' => 'private-report-sentinel', 'created_at' => $past]);

        $response = $this->adminRequest('GET', 'dashboard/overview?period=last_7_days', $session)->assertOk()
            ->assertJsonPath('data.users.total', 2)->assertJsonPath('data.users.verified_email', 1)
            ->assertJsonPath('data.users.suspended', 1)->assertJsonPath('data.users.new_registrations', 2)
            ->assertJsonPath('data.progress.active_trackers', 1)->assertJsonPath('data.progress.archived_trackers', 1)
            ->assertJsonPath('data.progress.entries_in_period', 1)->assertJsonPath('data.moderation.urgent_reports', 1);
        $this->assertStringNotContainsString('private-entry-sentinel', $response->getContent());
        $this->assertStringNotContainsString('private-report-sentinel', $response->getContent());
    }

    public function test_cache_respects_normalized_filters_scope_and_generation_time_without_per_row_queries(): void
    {
        [$super, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $session = $this->authenticate($super, $codes[0]);
        $first = $this->adminRequest('GET', 'dashboard/overview', $session)->assertOk();
        $generated = $first->json('data.generated_at');
        User::factory()->count(50)->create(['created_at' => now()->subDay()]);

        $this->travel(30)->seconds();
        $this->adminRequest('GET', 'dashboard/overview?period=last_30_days&granularity=day', $session)->assertOk()
            ->assertJsonPath('data.generated_at', $generated)->assertJsonPath('data.users.total', 0);
        $this->adminRequest('GET', 'dashboard/overview?granularity=week', $session)->assertOk()->assertJsonPath('data.users.total', 50);
        $this->adminRequest('GET', 'dashboard/overview?period=last_7_days', $session)->assertOk()->assertJsonPath('data.users.total', 50);
        $this->adminRequest('GET', 'dashboard/overview')->assertUnauthorized();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->adminRequest('GET', 'dashboard/overview?period=yesterday', $session)->assertOk();
        $small = $this->analyticsQueryCount();
        User::factory()->count(100)->create(['created_at' => now()->subDay()]);
        DB::flushQueryLog();
        $this->adminRequest('GET', 'dashboard/overview?period=yesterday&granularity=week', $session)->assertOk();
        $large = $this->analyticsQueryCount();
        DB::disableQueryLog();
        $this->assertSame($small, $large);
        $this->assertLessThan(30, $large);

        $this->travel(31)->seconds();
        $fresh = $this->adminRequest('GET', 'dashboard/overview', $session)->assertOk()->assertJsonPath('data.users.total', 150);
        $this->assertNotSame($generated, $fresh->json('data.generated_at'));
    }

    private function analyticsQueryCount(): int
    {
        return count(array_filter(DB::getQueryLog(), static fn (array $entry): bool => str_starts_with(strtolower($entry['query']), 'select ')
            && ! preg_match('/\bfrom\s+.(?:cache(?:_locks)?|admins|admin_sessions|admin_two_factor)\b/i', $entry['query'])
        ));
    }

    public function test_dashboard_requests_have_a_separate_per_administrator_limit(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $session = $this->authenticate($admin, $codes[0]);
        for ($i = 0; $i < 60; $i++) {
            $this->adminRequest('GET', 'dashboard/overview', $session)->assertOk();
        }
        $this->adminRequest('GET', 'dashboard/overview', $session)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->adminRequest('GET', 'auth/me', $session)->assertOk();
    }
}
