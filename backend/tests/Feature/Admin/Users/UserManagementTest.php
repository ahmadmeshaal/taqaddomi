<?php

namespace Tests\Feature\Admin\Users;

use App\Models\Account\User;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use App\Models\Creator\CreatorProfile;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class UserManagementTest extends AdminAuthTestCase
{
    public function test_list_search_filters_and_sorting_preserve_identity_and_permission_boundaries(): void
    {
        [$ordinary, , $codes] = $this->createAdminWithTotp();
        [$super, , $superCodes] = $this->createAdminWithTotp(['role' => 'super_admin']);
        $adult = User::factory()->create(['full_name' => 'Read_Only', 'username' => 'reader_one', 'email' => 'lookup@example.test',
            'date_of_birth' => today()->subYears(28), 'created_at' => now()->subDays(3), 'email_verified_at' => now()->subDays(2)]);
        $minor = User::factory()->create(['full_name' => 'ReadXOnly', 'date_of_birth' => today()->subYears(15),
            'email_verified_at' => null, 'account_status' => 'suspended', 'created_at' => now()->subDays(2)]);
        $creator = CreatorProfile::factory()->create(['user_id' => $adult->id]);
        Subscription::factory()->create(['user_id' => $adult->id, 'plan_id' => Plan::factory()->create(['slug' => 'premium-monthly'])->id,
            'starts_at' => now()->subDay()]);
        $this->adminRequest('GET', 'users')->assertUnauthorized();
        $this->adminRequest('GET', 'users/999999999')->assertUnauthorized();
        $pending = $this->beginLogin($ordinary);
        $this->adminRequest('GET', 'users', $pending)->assertUnauthorized();
        $client = $this->verifyCode($pending, $codes[0])->assertOk();
        $privileged = $this->authenticate($super, $superCodes[0]);

        Route::middleware('web')->get('/test/regular-login', function () use ($adult) {
            Auth::guard('web')->login($adult);

            return response()->noContent();
        });
        $webCookie = $this->get('/test/regular-login')->assertNoContent()->getCookie(config('session.cookie'), false);
        $this->adminRequest('GET', 'users', cookies: [$webCookie->getName() => $webCookie->getValue()])->assertUnauthorized();

        $this->adminRequest('GET', 'users?per_page=1', $client)->assertOk()
            ->assertJsonPath('data.items.0.id', $minor->id)->assertJsonPath('data.pagination.total', 2)
            ->assertJsonMissingPath('data.items.0.email')->assertJsonMissingPath('data.items.0.date_of_birth');
        $this->adminRequest('GET', 'users?search=Read%5FOnly', $client)->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $adult->id);
        $this->adminRequest('GET', 'users?search='.$minor->id.'&status=suspended&email_verified=false&age_group=minor', $client)
            ->assertOk()->assertJsonPath('data.items.0.id', $minor->id);
        $this->adminRequest('GET', 'users?sort_by=full_name&sort_direction=asc&per_page=1&page=2', $client)
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2);
        $this->adminRequest('GET', 'users?search=lookup%40example.test', $client)->assertOk()->assertJsonCount(0, 'data.items');
        $this->adminRequest('GET', 'users?search=lookup%40example.test&is_creator=true&plan=premium', $privileged)
            ->assertOk()->assertJsonPath('data.items.0.id', $adult->id)->assertJsonPath('data.items.0.is_creator', true);
        $this->adminRequest('GET', 'users?plan=premium', $client)->assertForbidden();
        $this->adminRequest('GET', 'users?is_creator=true', $client)->assertForbidden();
        foreach (['sort_by=password', 'status=unknown', 'per_page=101', 'registered_from=2026-04-30&registered_to=2026-03-01'] as $query) {
            $this->adminRequest('GET', 'users?'.$query, $client)->assertUnprocessable();
        }
        $this->assertSame($adult->id, $creator->user_id);
    }

    public function test_statistics_and_details_show_only_operational_information(): void
    {
        [$actor, , $codes] = $this->createAdminWithTotp();
        $client = $this->authenticate($actor, $codes[0]);
        $this->adminRequest('GET', 'users/statistics', $client)->assertOk()->assertJsonPath('data.total', 0);
        $minor = User::factory()->create(['date_of_birth' => today()->subYears(15), 'created_at' => now()->subDay(),
            'verification_token_hash' => 'private-hash-sentinel', 'remember_token' => 'private-token-sentinel']);
        $tracker = Tracker::factory()->create(['user_id' => $minor->id, 'title' => 'private-tracker-sentinel', 'archived_at' => now()]);
        Entry::factory()->create(['tracker_id' => $tracker->id, 'content' => 'private-journal-sentinel', 'created_at' => now()->subDay()]);

        $details = $this->adminRequest('GET', 'users/'.$minor->id, $client)->assertOk()
            ->assertJsonPath('data.account.id', $minor->id)->assertJsonMissingPath('data.account.email')
            ->assertJsonMissingPath('data.account.date_of_birth')->assertJsonMissingPath('data.creator_summary')
            ->assertJsonMissingPath('data.subscription_summary');
        $activity = $this->adminRequest('GET', 'users/'.$minor->id.'/activity-summary?period=last_7_days', $client)
            ->assertOk()->assertJsonPath('data.total_entries', 1)->assertJsonPath('data.archived_trackers', 1)
            ->assertJsonPath('data.active_trackers', 0)->assertJsonMissingPath('data.entries_in_period')
            ->assertJsonMissingPath('data.accepted_followers');
        foreach (['private-hash-sentinel', 'private-token-sentinel', 'private-tracker-sentinel', 'private-journal-sentinel'] as $secret) {
            $this->assertStringNotContainsString($secret, $details->getContent().$activity->getContent());
        }
        $dashboard = $this->adminRequest('GET', 'dashboard/overview?period=last_7_days', $client)->assertOk();
        $this->adminRequest('GET', 'users/statistics?period=last_7_days', $client)->assertOk()
            ->assertJsonPath('data.total', $dashboard->json('data.users.total'))
            ->assertJsonPath('data.new_registrations', $dashboard->json('data.users.new_registrations'));
        $this->adminRequest('GET', 'users/999999999', $client)->assertNotFound();
    }
}
