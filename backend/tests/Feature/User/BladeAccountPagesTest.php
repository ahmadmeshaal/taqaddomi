<?php

namespace Tests\Feature\User;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BladeAccountPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_is_available_to_guests_and_keeps_root_api_and_user_redirects(): void
    {
        $this->withoutVite();
        $this->get('/', ['Accept' => 'text/html'])->assertOk()->assertViewIs('user.landing')
            ->assertSee('id="tracker-types"', false)->assertSee('id="community-feed"', false)
            ->assertSee('id="pricing-faq"', false)->assertSee('id="faq"', false);
        $this->getJson('/')->assertOk()->assertJsonPath('message', 'Taqaddomi API.');

        $user = \App\Models\Account\User::factory()->create();
        $this->actingAs($user, 'web')->get('/', ['Accept' => 'text/html'])->assertRedirect('/app');
    }

    public function test_arabic_landing_uses_marketing_copy_without_claiming_future_features_are_live(): void
    {
        $this->withoutVite();
        $this->withSession(['user_locale' => 'ar', 'user_theme' => 'dark'])->get('/', ['Accept' => 'text/html'])
            ->assertOk()->assertSee('lang="ar" dir="rtl"', false)
            ->assertSee('لا تكتفِ بوضع علامة الإنجاز.')
            ->assertSee('ميزات المجتمع قيد التطوير.')
            ->assertSee('قريبًا')
            ->assertDontSee('Don’t just check it off.');
        $this->withSession(['user_locale' => 'en', 'user_theme' => 'light'])->get('/', ['Accept' => 'text/html'])
            ->assertOk()->assertSee('Don’t just check it off.');
    }

    public function test_guest_forms_render_without_react_and_dashboard_requires_authentication(): void
    {
        $this->withoutVite();
        $this->get('/login')->assertOk()->assertViewIs('user.auth.credentials')->assertSee('مرحبًا بعودتك')
            ->assertSee('name="_token"', false)->assertDontSee('id="root"', false);
        $this->get('/register')->assertOk()->assertSee('name="date_of_birth"', false);
        $this->get('/app')->assertRedirect('/login');
        $this->getJson('/api/v1/user/auth/me')->assertUnauthorized();
    }

    public function test_authenticated_workflows_render_and_private_resources_stay_private(): void
    {
        $this->withoutVite();
        $user = \App\Models\Account\User::factory()->create(['username' => 'blade-owner', 'password' => 'Safe!Password123', 'account_visibility' => 'private']);
        $login = $this->post('/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertRedirect('/app');
        $cookie = config('session.cookie');
        $this->withUnencryptedCookie($cookie, $login->getCookie($cookie, false)->getValue());
        foreach (['/app', '/app/profile', '/app/settings', '/app/onboarding', '/app/my-trackers', '/app/add-entry',
            '/account/security', '/change-password', '/app/messages', '/app/notifications', '/app/community-feed', '/app/insights-and-recap'] as $path) {
            $this->get($path)->assertOk();
        }
        $this->post('/app/my-trackers', ['type' => 'journey', 'title' => 'Reading log'])->assertRedirect();
        $tracker = $user->trackers()->firstOrFail();
        $this->get('/app')->assertOk()->assertSee('type="search" name="q"', false);
        $this->get('/app/my-trackers?q=Reading')->assertOk()->assertSee('Reading log');
        $this->get('/app/my-trackers?q=Missing')->assertOk()->assertDontSee('Reading log');
        $this->get('/app/my-trackers/'.$tracker->id)->assertOk()->assertSee('Reading log')
            ->assertSee('class="details-stats"', false)->assertSee('id="edit-tracker"', false);
        $this->post('/app/my-trackers/'.$tracker->id.'/entries', ['content' => 'Read a chapter'])->assertRedirect();
        $entry = $tracker->entries()->firstOrFail();
        $this->get('/app/my-trackers/'.$tracker->id)->assertOk()->assertSee('Read a chapter')
            ->assertSee('id="edit-entry-'.$entry->id.'"', false);
        $this->get('/app/my-trackers/'.$tracker->id.'?month='.today()->format('Y-m').'&date='.today()->toDateString())
            ->assertOk()->assertSee('class="tracker-calendar-selection"', false)
            ->assertSee('is-selected', false);
        $this->get('/trackers/'.$tracker->id)->assertNotFound();
        $this->get('/users/blade-owner')->assertNotFound();
    }

    public function test_html_registration_uses_private_account_flow_and_validation(): void
    {
        Http::fake(['*' => Http::response(str_repeat('A', 35).':0')]);
        $this->from('/register')->post('/register', [])->assertRedirect('/register')->assertSessionHasErrors('email');
        $this->post('/register', [
            'full_name' => 'Blade Tester', 'username' => 'blade.tester', 'email' => 'blade@example.test',
            'date_of_birth' => now()->subYears(17)->toDateString(),
            'password' => 'Safe!Password123', 'password_confirmation' => 'Safe!Password123',
        ])->assertRedirect('/app');
        $this->assertDatabaseHas('users', ['username' => 'blade.tester', 'account_visibility' => 'private']);
        $this->assertAuthenticated('web');
        $this->assertGuest('admin');
    }

    public function test_m06_profile_links_and_sensitive_settings_use_existing_api_validation(): void
    {
        $this->withoutVite();
        $owner = \App\Models\Account\User::factory()->create([
            'username' => 'profile-m06', 'password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01',
        ]);
        $login = $this->post('/login', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertRedirect('/app');
        $this->withUnencryptedCookie(config('session.cookie'), $login->getCookie(config('session.cookie'), false)->getValue());
        $this->get('/app/profile')->assertOk()->assertSee('name="external_links_text"', false);
        $this->withCredentials();
        $this->patchJson('/api/v1/user/me/profile', ['external_links' => ['https://example.test']])->assertOk()
            ->assertJsonPath('data.external_links', ['https://example.test']);
        $this->patchJson('/api/v1/user/me/profile', ['external_links' => []])->assertOk()
            ->assertJsonPath('data.external_links', []);
        $response = $this->get('/app/settings')->assertOk();
        preg_match_all('/<input\b[^>]*name="current_password"[^>]*>/', $response->getContent(), $inputs);
        $this->assertNotEmpty($inputs[0]);
        foreach ($inputs[0] as $input) {
            $this->assertDoesNotMatchRegularExpression('/\brequired\b/', $input);
        }
        $this->postJson('/api/v1/user/me/username', ['username' => 'no_proof'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
    }

    public function test_m061_entry_link_edit_filter_and_onboarding_prompt(): void
    {
        $this->withoutVite();
        $owner = \App\Models\Account\User::factory()->create(['password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01']);
        $active = \App\Models\Tracking\Tracker::factory()->active()->create(['user_id' => $owner->id, 'title' => 'Active M061']);
        \App\Models\Tracking\Tracker::factory()->completed()->create(['user_id' => $owner->id, 'title' => 'Completed M061']);
        \App\Models\Tracking\Tracker::factory()->archived()->create(['user_id' => $owner->id, 'title' => 'Archived M061']);
        $login = $this->post('/login', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertRedirect('/app');
        $this->withUnencryptedCookie(config('session.cookie'), $login->getCookie(config('session.cookie'), false)->getValue());
        $this->post('/preferences', ['locale' => 'en', 'theme' => 'light'])->assertRedirect();
        $this->get('/app')->assertOk()->assertSee('Finish setting up your account (optional)');
        $this->get('/app/add-entry?status=archived')->assertOk()->assertSee('Active M061')->assertDontSee('Completed M061')->assertDontSee('Archived M061');
        $this->get('/app/my-trackers?status=completed')->assertOk()->assertSee('Completed M061')->assertDontSee('Active M061');

        $path = '/app/my-trackers/'.$active->id;
        $this->post($path.'/entries', ['content' => 'Linked entry', 'link' => 'https://example.test/original'])->assertRedirect($path);
        $entry = $active->entries()->firstOrFail();
        $link = $entry->attachments()->firstOrFail();
        $this->get($path)->assertOk()->assertSee('value="https://example.test/original"', false);
        $this->patch($path.'/entries/'.$entry->id, ['content' => 'Preserved link'])->assertRedirect($path);
        $this->assertSame($link->id, $entry->attachments()->firstOrFail()->id);
        $this->patch($path.'/entries/'.$entry->id, ['link' => 'https://example.test/changed'])->assertRedirect($path);
        $this->assertSame('https://example.test/changed', $entry->attachments()->firstOrFail()->external_url);
        $this->patch($path.'/entries/'.$entry->id, ['link' => ''])->assertRedirect($path);
        $this->assertFalse($entry->attachments()->exists());

        $this->withCredentials()->postJson('/api/v1/user/me/onboarding', ['action' => 'skip'])->assertOk();
        $this->get('/app')->assertOk()->assertDontSee('Finish setting up your account (optional)');
    }

    public function test_m01_auth_views_preferences_remember_me_and_logout(): void
    {
        $this->withoutVite();

        foreach (['/forgot-password', '/reset-password', '/verify-email', '/account/recover', '/google/error'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('id="root"', false);
        }
        $this->get('/google/error')->assertSee(route('pages.recover'), false);

        $this->withSession(['user_google_pending' => [
            'full_name' => 'Google Tester', 'email' => 'google.tester@example.test', 'expires' => now()->addMinutes(10)->timestamp,
        ]])->get('/google/complete')->assertOk()->assertSee('google.tester@example.test')->assertSee(route('pages.login'), false);

        $this->from('/login')->post('/preferences', ['locale' => 'ar', 'theme' => 'dark'])->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('lang="ar"', false)->assertSee('dir="rtl"', false)->assertSee('data-theme="dark"', false);

        $this->from('/login')->post('/preferences', ['locale' => 'en', 'theme' => 'light'])->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('lang="en"', false)->assertSee('dir="ltr"', false)->assertSee('data-theme="light"', false);

        $user = \App\Models\Account\User::factory()->create(['username' => 'remember-owner', 'password' => 'Safe!Password123', 'account_visibility' => 'private']);
        $login = $this->post('/login', ['identity' => $user->email, 'password' => 'Safe!Password123', 'remember' => '1'])->assertRedirect('/app');
        $cookie = config('session.cookie');
        $this->withUnencryptedCookie($cookie, $login->getCookie($cookie, false)->getValue());

        $this->get('/account/security')->assertOk()->assertSee('Remember Me enabled');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest('web');
    }

    public function test_email_verification_action_is_in_the_header_only_until_verified(): void
    {
        $this->withoutVite();
        $user = \App\Models\Account\User::factory()->unverified()->create(['password' => 'Safe!Password123']);
        $login = $this->post('/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertRedirect('/app');
        $cookie = config('session.cookie');
        $this->withUnencryptedCookie($cookie, $login->getCookie($cookie, false)->getValue());

        $this->get('/app')->assertOk()
            ->assertSeeInOrder([
                '<header class="topbar"',
                'aria-controls="user-email-verification"',
                'mark_email_unread',
                'id="user-email-verification"',
                '/api/v1/user/auth/verification-resend',
                '</header>',
                '<main class="dashboard-page">',
            ], false)
            ->assertDontSee('<section class="profile-feedback" role="status">', false);

        $user->forceFill(['email_verified_at' => now()])->save();
        $this->app['auth']->forgetGuards();
        $this->get('/app')->assertOk()
            ->assertDontSee('id="user-email-verification"', false);
    }

    public function test_m02_profile_real_counts_tracker_cards_and_public_visibility(): void
    {
        $this->withoutVite();

        $owner = \App\Models\Account\User::factory()->create([
            'username' => 'public-m02', 'password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01',
            'email_verified_at' => now(), 'account_visibility' => 'public',
            'bio' => 'Public bio', 'city' => 'Hidden city', 'profile_preferences' => ['show_bio' => true, 'show_city' => false],
        ]);
        $sharedTracker = \App\Models\Tracking\Tracker::factory()->create(['user_id' => $owner->id, 'type' => 'journey', 'title' => 'Shared Journey', 'visibility' => 'shared']);
        $privateTracker = \App\Models\Tracking\Tracker::factory()->create(['user_id' => $owner->id, 'type' => 'journey', 'title' => 'Secret Journey', 'visibility' => 'private']);
        \App\Models\Tracking\Entry::factory()->create(['tracker_id' => $sharedTracker->id, 'visibility' => 'shared']);
        \App\Models\Tracking\Entry::factory()->create(['tracker_id' => $sharedTracker->id, 'visibility' => 'private']);
        \App\Models\Tracking\Entry::factory()->create(['tracker_id' => $privateTracker->id, 'visibility' => 'private']);

        // Guest viewing public profile sees only public bio, shared tracker, and public counts (1 tracker, 1 entry).
        $this->get('/users/public-m02')->assertOk()
            ->assertDontSee('id="root"', false)
            ->assertSee('Public bio')->assertDontSee('Hidden city')
            ->assertSee('Shared Journey')->assertDontSee('Secret Journey')
            ->assertSee('profile-recent-trackers')->assertDontSee('profile-editor-dialog')
            ->assertDontSee('cover-change-button')
            ->assertSee('1 متتبع · 1 إدخال');

        // Owner viewing own profile sees all non-archived trackers and entries (2 trackers, 3 entries).
        $login = $this->post('/login', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertRedirect('/app');
        $this->withUnencryptedCookie(config('session.cookie'), $login->getCookie(config('session.cookie'), false)->getValue());
        $this->get('/app/profile')->assertOk()
            ->assertSee('Shared Journey')->assertSee('Secret Journey')
            ->assertSee('profile-recent-trackers')->assertSee('profile-editor-cancel')
            ->assertSee('profile-images-title')->assertSee('social-tabs')
            ->assertSee('2 متتبع · 3 إدخال');
    }

    public function test_m03_habit_streaks_check_in_filters_and_public_tracker_blade(): void
    {
        $this->withoutVite();

        $owner = \App\Models\Account\User::factory()->create([
            'username' => 'tracker-m03', 'password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01',
            'email_verified_at' => now(), 'account_visibility' => 'public',
        ]);
        $category = \App\Models\Tracking\Category::factory()->create(['is_active' => true, 'name_en' => 'Focus', 'name_ar' => 'تركيز']);
        $login = $this->post('/login', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertRedirect('/app');
        $this->withUnencryptedCookie(config('session.cookie'), $login->getCookie(config('session.cookie'), false)->getValue());

        $this->post('/app/my-trackers', [
            'type' => 'habit', 'title' => 'Daily Walk', 'visibility' => 'public', 'category_id' => $category->id,
            'schedule' => ['rule_type' => 'daily'],
        ])->assertRedirect();
        $habit = $owner->trackers()->where('title', 'Daily Walk')->firstOrFail();

        $this->get('/app/my-trackers?visibility=public&category_id='.$category->id)->assertOk()->assertSee('Daily Walk');
        $this->get('/app/add-entry')->assertOk()->assertSee('Daily Walk');

        $this->post('/app/my-trackers/'.$habit->id.'/check-in', [
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
            'activity_date' => $habit->localToday()->toDateString(),
        ])->assertRedirect('/app/my-trackers/'.$habit->id);

        $this->get('/app/my-trackers/'.$habit->id)->assertOk()
            ->assertSee('السلسلة الحالية')
            ->assertSee('أطول سلسلة')
            ->assertSee('id="edit-tracker-rule"', false)
            ->assertSee('1 / 1');

        // Public tracker view for guest hides private entries and shows shared tracker.
        \App\Models\Tracking\Entry::factory()->create(['tracker_id' => $habit->id, 'title' => 'Shared Note', 'visibility' => 'shared']);
        \App\Models\Tracking\Entry::factory()->create(['tracker_id' => $habit->id, 'title' => 'Private Note', 'visibility' => 'private']);
        $this->post('/logout')->assertRedirect('/login');

        $this->get('/trackers/'.$habit->id)->assertOk()
            ->assertDontSee('id="root"', false)
            ->assertSee('Daily Walk')
            ->assertSee('Shared Note')
            ->assertDontSee('id="edit-tracker"', false)
            ->assertDontSee('Private Note');
    }

    public function test_archived_habit_edit_keeps_schedule_read_only(): void
    {
        $this->withoutVite();
        $owner = \App\Models\Account\User::factory()->create(['password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01', 'email_verified_at' => now()]);
        $habit = \App\Models\Tracking\Tracker::factory()->habit()->archived()->create(['user_id' => $owner->id]);
        \App\Models\Tracking\HabitRuleVersion::factory()->create(['tracker_id' => $habit->id]);
        $login = $this->post('/login', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertRedirect('/app');
        $this->withUnencryptedCookie(config('session.cookie'), $login->getCookie(config('session.cookie'), false)->getValue());

        $this->get('/app/my-trackers/'.$habit->id)->assertOk()
            ->assertSee('id="edit-tracker-name"', false)
            ->assertDontSee('id="edit-tracker-rule"', false);
    }

    public function test_m04_dashboard_activity_calendar_overview_and_analytics_blade(): void
    {
        $this->withoutVite();

        $owner = \App\Models\Account\User::factory()->create([
            'username' => 'dash-m04', 'password' => 'Safe!Password123', 'date_of_birth' => '1990-01-01',
        ]);
        $category = \App\Models\Tracking\Category::factory()->create(['is_active' => true, 'name_en' => 'Health', 'name_ar' => 'صحة']);
        $journey = \App\Models\Tracking\Tracker::factory()->create(['user_id' => $owner->id, 'type' => 'journey', 'title' => 'Morning Run', 'category_id' => $category->id]);
        \App\Models\Tracking\Entry::factory()->create(['tracker_id' => $journey->id, 'title' => 'Ran 5k', 'duration_minutes' => 30]);

        $login = $this->post('/login', ['identity' => $owner->email, 'password' => 'Safe!Password123'])->assertRedirect('/app');
        $this->withUnencryptedCookie(config('session.cookie'), $login->getCookie(config('session.cookie'), false)->getValue());

        $this->get('/app?range=7&interval=day')->assertOk()
            ->assertDontSee('id="root"', false)
            ->assertSee('إيقاع الأسبوع')
            ->assertSee('تقويم النشاط')
            ->assertSee('ملخص التقدم')
            ->assertSee('تحليلاتك الشخصية')
            ->assertSee('النشاط حسب المتتبع')
            ->assertSee('النشاط حسب التصنيف')
            ->assertSee('Morning Run')
            ->assertSee('صحة');

        $this->from('/app')->post('/preferences', ['locale' => 'en', 'theme' => 'dark'])->assertRedirect('/app');
        $this->get('/app?range=30&type=journey&tracker_id='.$journey->id)->assertOk()
            ->assertSee('Weekly rhythm')
            ->assertSee('Activity Calendar')
            ->assertSee('Progress overview')
            ->assertSee('Personal analytics')
            ->assertSee('Clear tracker filter')
            ->assertSee('Habit scoring periods')
            ->assertSee('Activity by category')
            ->assertSee('Health');
    }
}
