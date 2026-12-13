<?php

namespace Tests\Feature\Admin\Dashboard;

use App\Models\Account\User;
use App\Models\Admin\SystemSetting;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class ProgressAnalyticsTest extends AdminAuthTestCase
{
    public function test_wapm_counts_distinct_owners_in_comparable_local_weeks_using_documentation_time(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00', 'UTC'));
        $session = $this->authenticate($admin, $codes[0]);
        $first = User::factory()->create(['account_status' => 'suspended']);
        $second = User::factory()->create();
        $third = User::factory()->create();
        $other = User::factory()->create();
        $firstTracker = Tracker::factory()->create(['user_id' => $first->id]);
        $habit = Tracker::factory()->habit()->create(['user_id' => $first->id]);
        $secondTracker = Tracker::factory()->create(['user_id' => $second->id]);
        $thirdTracker = Tracker::factory()->create(['user_id' => $third->id]);
        $outside = Tracker::factory()->create(['user_id' => $other->id]);
        foreach ([
            [$firstTracker, '2026-11-28 21:00:00'], [$habit, '2026-11-29 03:00:00'],
            [$secondTracker, '2026-11-30 05:00:00'], [$thirdTracker, '2026-11-24 08:59:59'],
            [$outside, '2026-11-28 20:59:59'], [$outside, '2026-12-01 09:00:00'],
        ] as [$tracker, $time]) {
            Entry::factory()->create(['tracker_id' => $tracker->id, 'created_at' => $time,
                'activity_date' => '2026-11-01', 'content' => 'private-journal-sentinel', 'streak_eligible' => false]);
        }
        foreach (['completed', 'active', 'completed'] as $state) {
            DB::table('tracker_status_events')->insert(['tracker_id' => $firstTracker->id, 'new_status' => $state,
                'occurred_at' => '2026-11-30 08:00:00', 'effective_date' => '2026-11-30']);
        }
        $response = $this->adminRequest('GET', 'dashboard/progress-activity?period=this_week', $session)->assertOk()
            ->assertJsonPath('data.wapm.week_start', '2026-11-29')->assertJsonPath('data.wapm.current_week', 2)
            ->assertJsonPath('data.wapm.previous_week', 1)->assertJsonPath('data.summary.entries_in_period', 3)
            ->assertJsonPath('data.summary.habit_entries', 1)->assertJsonPath('data.summary.average_entries_per_progress_maker', 1.5)
            ->assertJsonPath('data.period.start_utc', '2026-11-28T21:00:00+00:00')
            ->assertJsonPath('data.wapm_series.0.progress_makers', 2);
        $this->assertStringNotContainsString('private-journal-sentinel', $response->getContent());
        $this->adminRequest('GET', 'dashboard/trackers?period=this_week', $session)->assertOk()
            ->assertJsonPath('data.summary.completion_events_in_period', 2)->assertJsonPath('data.summary.completed_trackers', 0)
            ->assertJsonPath('data.habits.completion_rate.available', false);

        SystemSetting::create(['key' => 'dashboard.timezone', 'value' => 'UTC']);
        $this->adminRequest('GET', 'dashboard/progress-activity?period=this_week', $session)->assertOk()
            ->assertJsonPath('data.period.start_utc', '2026-11-29T00:00:00+00:00')
            ->assertJsonPath('data.summary.entries_in_period', 2);
    }

    public function test_period_validation_presets_buckets_and_comparison_have_stable_boundaries(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $this->travelTo(Carbon::parse('2026-12-05 09:00:00', 'UTC'));
        $session = $this->authenticate($admin, $codes[0]);
        foreach (['2026-11-30 20:59:59', '2026-11-30 21:00:00', '2026-12-02 20:59:59', '2026-12-02 21:00:00'] as $time) {
            User::factory()->create(['created_at' => $time]);
        }
        $r = $this->adminRequest('GET', 'dashboard/user-growth?period=custom&from=2026-12-01&to=2026-12-02', $session)
            ->assertOk()->assertJsonPath('data.new_registrations', 2)
            ->assertJsonPath('data.registration_comparison.previous', 1)
            ->assertJsonPath('data.series.0.date', '2026-12-01')->assertJsonPath('data.series.1.registrations', 1)
            ->assertJsonPath('data.is_partial_period', false);
        $this->assertCount(2, $r->json('data.series'));
        $this->adminRequest('GET', 'dashboard/user-growth?period=this_week', $session)->assertOk()
            ->assertJsonPath('data.is_partial_period', true)->assertJsonPath('data.series.0.registrations', 0);
        $this->adminRequest('GET', 'dashboard/user-growth?period=last_week&granularity=week', $session)->assertOk()
            ->assertJsonPath('data.series.0.week_start', '2026-11-22')->assertJsonPath('data.registration_comparison.percentage_change', null);
        $this->adminRequest('GET', 'dashboard/user-growth?period=this_year', $session)->assertOk()
            ->assertJsonPath('data.series.0.month', '2026-01')->assertJsonCount(12, 'data.series');
        $this->adminRequest('GET', 'dashboard/user-growth?period=custom&from=2025-12-05&to=2026-12-05&granularity=day', $session)
            ->assertOk()->assertJsonCount(366, 'data.series')->assertJsonPath('data.series.365.date', '2026-12-05');
        foreach ([
            'today' => '2026-12-05', 'yesterday' => '2026-12-04', 'last_7_days' => '2026-11-29',
            'last_30_days' => '2026-11-06', 'last_90_days' => '2026-09-07', 'this_month' => '2026-12-01', 'last_month' => '2026-11-01',
        ] as $period => $start) {
            $this->adminRequest('GET', 'dashboard/user-growth?period='.$period, $session)->assertOk()->assertJsonPath('data.period.from', $start);
        }
        foreach (['period=invalid', 'granularity=hour', 'period=custom',
            'period=custom&from=2026-12-02&to=2026-12-01', 'period=custom&from=2024-01-01&to=2026-12-01',
            'period=last_week&from=2026-12-01', 'period=custom&from=2026-02-30&to=2026-12-01',
        ] as $query) {
            $this->adminRequest('GET', 'dashboard/user-growth?'.$query, $session)->assertUnprocessable()
                ->assertJsonPath('code', 'VALIDATION_ERROR');
        }
    }
}
