<?php

namespace Tests\Feature\User;

use App\Jobs\PreparePersonalExport;
use App\Models\Account\DataExport;
use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Media\MediaAsset;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Category;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Account\PersonalExportScope;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function login(array $attributes = []): User
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.7.'.random_int(1, 254).'.'.random_int(1, 254)]);
        Notification::fake();
        $this->withCredentials();
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token');
        $this->withUnencryptedCookies([config('session.cookie') => $csrf->getCookie(config('session.cookie'), false)->getValue()]);
        $user = User::factory()->create(array_replace(['date_of_birth' => '1990-01-01', 'password' => 'Safe!Password123', 'email_verified_at' => null], $attributes));
        $user->refresh();
        $login = $this->postJson('/api/v1/user/auth/login', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $login->getCookie(config('session.cookie'), false)->getValue()]);

        return $user;
    }

    public function test_private_owner_and_public_projection_obey_verification_age_and_blocking(): void
    {
        $user = $this->login();
        $this->getJson('/api/v1/user/me/profile')->assertOk()->assertJsonPath('data.full_name', $user->full_name);
        $this->patchJson('/api/v1/user/me/profile', ['bio' => 'My bio', 'account_visibility' => 'public'])->assertUnprocessable();
        $this->getJson('/api/v1/user/profiles/'.$user->username)->assertNotFound();
        $user->forceFill(['email_verified_at' => now(), 'account_visibility' => 'public', 'bio' => 'My bio', 'city' => 'Private city', 'profile_preferences' => ['show_bio' => true]])->save();
        $response = $this->getJson('/api/v1/user/profiles/'.$user->username)->assertOk()->assertJsonPath('data.bio', 'My bio');
        foreach (['email', 'date_of_birth', 'city', 'password', 'profile_preferences', 'account_status'] as $field) {
            $response->assertJsonMissingPath('data.'.$field);
        }
        $this->postJson('/api/v1/user/auth/logout');
        $viewer = $this->login();
        DB::table('blocks')->insert(['blocker_id' => $viewer->id, 'blocked_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson('/api/v1/user/profiles/'.$user->username)->assertNotFound();
    }

    public function test_minor_profile_restrictions_and_unverified_editing(): void
    {
        $this->login(['date_of_birth' => now()->subYears(16)->toDateString()]);
        $this->patchJson('/api/v1/user/me/profile', ['full_name' => 'اسم المستخدم', 'bio' => 'Private bio'])->assertOk();
        $this->patchJson('/api/v1/user/me/profile', ['external_links' => ['https://example.test']])->assertUnprocessable();
        $this->patchJson('/api/v1/user/me/profile', ['account_visibility' => 'public'])->assertUnprocessable();
        $this->patchJson('/api/v1/user/me/profile', ['external_links' => ['javascript:alert(1)']])->assertUnprocessable();
        $this->patchJson('/api/v1/user/me/settings', ['messaging_privacy' => 'everyone'])->assertUnprocessable();
    }

    public function test_optional_onboarding_validates_active_interests_and_persists_skip(): void
    {
        $user = $this->login();
        $category = Category::factory()->create(['is_active' => true]);
        $inactive = Category::factory()->create(['is_active' => false]);
        $this->postJson('/api/v1/user/me/onboarding', ['action' => 'save', 'current_step' => 1, 'interests' => [$category->id]])->assertOk();
        $this->assertTrue($user->interests()->where('categories.id', $category->id)->exists());
        $this->postJson('/api/v1/user/me/onboarding', ['action' => 'complete', 'interests' => [$inactive->id]])->assertUnprocessable();
        $this->postJson('/api/v1/user/me/onboarding', ['action' => 'skip'])->assertOk()->assertJsonPath('data.onboarding_state.skipped', true);
        $this->getJson('/api/v1/user/me/settings')->assertJsonPath('data.onboarding_state.current_step', 1);
    }

    public function test_settings_preserve_mandatory_security_and_validate_timezone(): void
    {
        $this->login();
        $this->patchJson('/api/v1/user/me/settings', ['locale' => 'en', 'theme' => 'dark', 'timezone' => 'UTC', 'notification_preferences' => ['security' => false, 'marketing' => true]])->assertOk()
            ->assertJsonPath('data.theme', 'dark')->assertJsonPath('data.notification_preferences.security', true);
        $this->patchJson('/api/v1/user/me/settings', ['timezone' => 'Moon/Base'])->assertUnprocessable();
    }

    public function test_safe_images_remain_owner_protected_and_reject_svg(): void
    {
        Storage::fake('local');
        $user = $this->login();
        $this->post('/api/v1/user/me/images/avatar', ['image' => UploadedFile::fake()->image('face.png', 32, 32)], ['Accept' => 'application/json'])->assertOk();
        $asset = $user->refresh()->avatarMedia;
        $this->assertStringStartsWith('profiles/'.$user->id.'/', $asset->storage_path);
        $this->assertSame('image/webp', $asset->mime_type);
        $this->get('/api/v1/user/profiles/'.$user->username.'/images/avatar')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->post('/api/v1/user/me/images/cover', ['image' => UploadedFile::fake()->createWithContent('unsafe.svg', '<svg onload="alert(1)"></svg>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->deleteJson('/api/v1/user/me/images/avatar')->assertOk()->assertJsonPath('data.avatar_url', null);
    }

    public function test_lifecycle_requires_confirmation_revokes_access_and_restores_explicitly(): void
    {
        $user = $this->login();
        $body = ['action' => 'deactivate', 'confirmation' => 'DEACTIVATE', 'acknowledged' => true, 'current_password' => 'wrong'];
        $this->postJson('/api/v1/user/me/lifecycle', $body)->assertUnprocessable();
        $body['current_password'] = 'Safe!Password123';
        $this->postJson('/api/v1/user/me/lifecycle', $body)->assertOk();
        $this->getJson('/api/v1/user/me/profile')->assertUnauthorized();
        $proof = $this->postJson('/api/v1/user/lifecycle/prove', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk()->assertJsonPath('data.status', 'deactivated');
        $this->withUnencryptedCookies([config('session.cookie') => $proof->getCookie(config('session.cookie'), false)->getValue()]);
        $this->postJson('/api/v1/user/lifecycle/restore', ['confirmation' => 'REACTIVATE', 'reviewed_visibility' => true])->assertOk();
        $this->assertSame('active', $user->refresh()->account_status);
        $this->assertSame('private', $user->account_visibility);
    }

    public function test_deletion_grace_period_is_enforced_without_permanent_purge(): void
    {
        $this->assertSame(30, config('user_auth.deletion_cancellation_days'));
        config(['user_auth.deletion_cancellation_days' => 14]);
        $user = $this->login();
        $this->postJson('/api/v1/user/me/lifecycle', ['action' => 'delete', 'confirmation' => 'DELETE', 'acknowledged' => true, 'current_password' => 'Safe!Password123'])->assertOk()->assertJsonPath('data.permanent_deletion_available', false);
        $this->travel(14)->days();
        $proof = $this->postJson('/api/v1/user/lifecycle/prove', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk()->assertJsonPath('data.can_restore', false);
        $this->withUnencryptedCookies([config('session.cookie') => $proof->getCookie(config('session.cookie'), false)->getValue()]);
        $this->postJson('/api/v1/user/lifecycle/restore', ['confirmation' => 'CANCEL DELETION', 'reviewed_visibility' => true])->assertConflict();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'account_status' => 'pending_deletion']);
    }

    public function test_export_is_free_private_authorized_and_contains_no_credentials(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = $this->login();
        $tracker = Tracker::factory()->create(['user_id' => $user->id]);
        Entry::factory()->create(['tracker_id' => $tracker->id, 'content' => 'My private export note']);
        $other = Entry::factory()->create(['content' => 'Third party secret']);
        $response = $this->postJson('/api/v1/user/me/exports', ['selection' => ['account', 'settings', 'tracking', 'community', 'messages', 'ai', 'transactions', 'media'], 'current_password' => 'Safe!Password123'])->assertAccepted();
        $id = $response->json('data.id');
        (new PreparePersonalExport($id))->handle();
        $this->assertDatabaseHas('data_exports', ['id' => $id, 'status' => 'completed']);
        $this->postJson('/api/v1/user/me/exports/'.$id.'/download', ['current_password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/v1/user/me/exports/'.$id.'/download', ['current_password' => 'Safe!Password123'])->assertOk();
        $asset = DataExport::findOrFail($id)->fileMedia;
        $zip = new \ZipArchive;
        $zip->open(Storage::disk('local')->path($asset->storage_path));
        $json = $zip->getFromName('personal-data.json');
        $zip->close();
        $this->assertStringContainsString($user->email, $json);
        $this->assertStringContainsString('My private export note', $json);
        $this->assertStringNotContainsString('Third party secret', $json);
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringNotContainsString('remember_token', $json);
    }

    public function test_admin_sessions_cannot_access_regular_profile_settings(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin')->getJson('/api/v1/user/me/profile')->assertUnauthorized();
        $this->patchJson('/api/v1/user/me/settings', ['theme' => 'dark'])->assertUnauthorized();
    }

    public function test_username_change_requires_identity_and_reserves_old_name(): void
    {
        $user = $this->login();
        $old = $user->username;
        $this->postJson('/api/v1/user/me/username', ['username' => 'new.name'])->assertUnprocessable();
        $this->postJson('/api/v1/user/me/username', ['username' => 'New.Name', 'current_password' => 'Safe!Password123'])->assertOk()->assertJsonPath('data.username', 'new.name');
        $this->assertDatabaseHas('username_registry', ['username' => $old, 'user_id' => $user->id, 'status' => 'reserved']);
        $this->postJson('/api/v1/user/me/username', ['username' => 'another.name', 'current_password' => 'Safe!Password123'])->assertConflict();
        $this->assertSame('new.name', $user->refresh()->username);
    }

    public function test_deletion_can_be_cancelled_once_with_identity_proof(): void
    {
        $user = $this->login();
        $this->postJson('/api/v1/user/me/lifecycle', ['action' => 'delete', 'confirmation' => 'DELETE', 'acknowledged' => true, 'current_password' => 'Safe!Password123'])->assertOk();
        $proof = $this->postJson('/api/v1/user/lifecycle/prove', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $proof->getCookie(config('session.cookie'), false)->getValue()]);
        $this->postJson('/api/v1/user/lifecycle/restore', ['confirmation' => 'CANCEL DELETION', 'reviewed_visibility' => true])->assertOk();
        $this->postJson('/api/v1/user/lifecycle/restore', ['confirmation' => 'CANCEL DELETION', 'reviewed_visibility' => true])->assertUnauthorized();
        $this->assertNull($user->refresh()->deletion_requested_at);
    }

    public function test_export_worker_cannot_publish_after_account_deactivation(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = $this->login();
        $response = $this->postJson('/api/v1/user/me/exports', ['selection' => ['account'], 'current_password' => 'Safe!Password123'])->assertAccepted();
        $this->postJson('/api/v1/user/me/lifecycle', ['action' => 'deactivate', 'confirmation' => 'DEACTIVATE', 'acknowledged' => true, 'current_password' => 'Safe!Password123'])->assertOk();
        (new PreparePersonalExport($response->json('data.id')))->handle();
        $this->assertDatabaseHas('data_exports', ['id' => $response->json('data.id'), 'status' => 'expired', 'file_media_id' => null]);
    }

    public function test_export_download_does_not_accept_another_accounts_id(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->login();
        $response = $this->postJson('/api/v1/user/me/exports', ['selection' => ['account'], 'current_password' => 'Safe!Password123'])->assertAccepted();
        $id = $response->json('data.id');
        (new PreparePersonalExport($id))->handle();
        $this->postJson('/api/v1/user/auth/logout')->assertOk();
        $this->login();
        $this->postJson('/api/v1/user/me/exports/'.$id.'/download', ['current_password' => 'Safe!Password123'])->assertNotFound();
    }

    public function test_profile_ignores_privilege_and_date_of_birth_mutation_attempts(): void
    {
        $user = $this->login(['date_of_birth' => '2010-01-01']);
        $this->patchJson('/api/v1/user/me/profile', ['full_name' => 'Allowed Name', 'date_of_birth' => '1990-01-01', 'email_verified_at' => now(), 'role' => 'admin'])->assertOk();
        $this->assertSame('2010-01-01', $user->refresh()->date_of_birth->toDateString());
        $this->assertNull($user->email_verified_at);
        $this->postJson('/api/v1/user/me/onboarding', ['action' => 'complete', 'interests' => array_fill(0, 11, 1)])->assertUnprocessable();
    }

    public function test_private_image_cannot_be_downloaded_after_logout(): void
    {
        Storage::fake('local');
        $user = $this->login();
        $this->post('/api/v1/user/me/images/cover', ['image' => UploadedFile::fake()->image('cover.png', 48, 16)], ['Accept' => 'application/json'])->assertOk();
        $this->postJson('/api/v1/user/auth/logout')->assertOk();
        $this->get('/api/v1/user/profiles/'.$user->username.'/images/cover', ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_private_transition_does_not_republish_content_when_account_becomes_public_again(): void
    {
        $user = $this->login(['email_verified_at' => now(), 'account_visibility' => 'public']);
        $tracker = Tracker::factory()->create(['user_id' => $user->id, 'visibility' => 'shared']);
        $entry = Entry::factory()->create(['tracker_id' => $tracker->id, 'visibility' => 'shared']);
        $this->patchJson('/api/v1/user/me/profile', ['account_visibility' => 'private'])->assertOk();
        $this->patchJson('/api/v1/user/me/profile', ['account_visibility' => 'public'])->assertOk();
        $this->assertSame('private', $tracker->refresh()->visibility);
        $this->assertSame('private', $entry->refresh()->visibility);
    }

    public function test_guests_can_read_only_eligible_public_profile_fields(): void
    {
        $public = User::factory()->create(['account_visibility' => 'public', 'email_verified_at' => now(), 'date_of_birth' => '1990-01-01']);
        $this->getJson('/api/v1/user/profiles/'.$public->username)->assertOk()->assertJsonPath('data.full_name', $public->full_name)
            ->assertJsonMissingPath('data.email')->assertJsonMissingPath('data.date_of_birth');
        $minor = User::factory()->create(['date_of_birth' => now()->subYears(16)->toDateString()]);
        $minor->forceFill(['account_visibility' => 'public'])->save();
        $this->getJson('/api/v1/user/profiles/'.$minor->username)->assertNotFound();
    }

    public function test_reactivation_cannot_clear_an_administrative_ban(): void
    {
        $user = $this->login();
        $this->postJson('/api/v1/user/me/lifecycle', ['action' => 'deactivate', 'confirmation' => 'DEACTIVATE', 'acknowledged' => true, 'current_password' => 'Safe!Password123'])->assertOk();
        $proof = $this->postJson('/api/v1/user/lifecycle/prove', ['identity' => $user->email, 'password' => 'Safe!Password123'])->assertOk();
        $this->withUnencryptedCookies([config('session.cookie') => $proof->getCookie(config('session.cookie'), false)->getValue()]);
        $ban = ModerationAction::factory()->create(['target_id' => $user->id, 'action_type' => 'ban_account']);
        $this->postJson('/api/v1/user/lifecycle/restore', ['confirmation' => 'REACTIVATE', 'reviewed_visibility' => true])->assertForbidden();
        $this->assertSame('deactivated', $user->refresh()->account_status);
        $this->assertNull($ban->refresh()->revoked_at);
    }

    public function test_profile_mutations_require_csrf_with_real_session_cookies(): void
    {
        $this->login();
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->patchJson('/api/v1/user/me/profile', ['bio' => 'No proof'])->assertStatus(419);
        $csrf = $this->getJson('/api/v1/user/auth/csrf-token')->assertOk();
        $this->withHeader('X-CSRF-TOKEN', $csrf->json('data.csrf_token'))->patchJson('/api/v1/user/me/profile', ['bio' => 'Authorized update'])->assertOk();
    }

    public function test_authored_message_export_excludes_received_unrelated_deleted_and_restricted_content_and_media(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = $this->login();
        $other = User::factory()->create();
        $conversation = Conversation::factory()->create(['created_by' => $user->id, 'requested_to' => $other->id, 'status' => 'accepted']);
        $safe = Message::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $user->id, 'content' => 'My authorized authored message']);
        Message::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $other->id, 'content' => 'Received content deferred to U09']);
        $deleted = Message::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $user->id, 'content' => 'Deleted body']);
        $deleted->delete();
        $restricted = Message::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $user->id, 'content' => 'Restricted body']);
        ModerationAction::factory()->create(['target_type' => 'message', 'target_id' => $restricted->id, 'action_type' => 'restrict_distribution']);
        Message::factory()->create(['sender_id' => $user->id, 'content' => 'Unrelated conversation body']);
        $asset = MediaAsset::factory()->create(['uploaded_by' => $user->id, 'storage_path' => 'message-fixtures/safe.webp', 'mime_type' => 'image/webp', 'processing_status' => 'ready']);
        $denied = MediaAsset::factory()->create(['uploaded_by' => $user->id, 'storage_path' => 'message-fixtures/denied.webp', 'mime_type' => 'image/webp', 'processing_status' => 'ready']);
        Storage::disk('local')->put($asset->storage_path, 'authorized synthetic fixture');
        Storage::disk('local')->put($denied->storage_path, 'restricted synthetic fixture');
        $safe->forceFill(['media_asset_id' => $asset->id])->save();
        $restricted->forceFill(['media_asset_id' => $denied->id])->save();
        $response = $this->postJson('/api/v1/user/me/exports', ['selection' => ['messages', 'media'], 'current_password' => 'Safe!Password123'])->assertAccepted();
        $id = $response->json('data.id');
        (new PreparePersonalExport($id))->handle();
        $export = DataExport::findOrFail($id);
        $this->assertSame('completed', $export->status);
        $zip = new \ZipArchive;
        $zip->open(Storage::disk('local')->path($export->fileMedia->storage_path));
        $json = $zip->getFromName('personal-data.json');
        $this->assertStringContainsString('My authorized authored message', $json);
        foreach (['Received content', 'Deleted body', 'Restricted body', 'Unrelated conversation', $other->email] as $excluded) {
            $this->assertStringNotContainsString($excluded, $json);
        }
        $this->assertNotFalse($zip->locateName('media/'.$asset->id.'.webp'));
        $this->assertFalse($zip->locateName('media/'.$denied->id.'.webp'));
        $zip->close();
        DB::table('blocks')->insert(['blocker_id' => $other->id, 'blocked_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/v1/user/me/exports/'.$id.'/download', ['current_password' => 'Safe!Password123'])->assertStatus(410);
        $this->assertSame('expired', $export->refresh()->status);
    }

    public function test_profile_write_rate_limit_rejects_additional_mutations(): void
    {
        $user = $this->login();
        for ($index = 0; $index < 10; $index++) {
            $this->patchJson('/api/v1/user/me/profile', ['bio' => 'Update '.$index])->assertOk();
        }
        $this->patchJson('/api/v1/user/me/profile', ['bio' => 'Over limit'])->assertStatus(429);
        $this->assertSame('Update 9', $user->refresh()->bio);
    }

    public function test_authored_export_omits_pending_blocked_and_age_ineligible_conversations(): void
    {
        $user = $this->login();
        $peers = [User::factory()->create(), User::factory()->create(['date_of_birth' => now()->subYears(16)->toDateString()]), User::factory()->create()];
        foreach ($peers as $index => $peer) {
            $conversation = Conversation::factory()->create(['created_by' => $user->id, 'requested_to' => $peer->id, 'status' => $index === 0 ? 'pending' : 'accepted']);
            Message::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $user->id, 'content' => 'Not exportable']);
            if ($index === 2) {
                DB::table('blocks')->insert(['blocker_id' => $user->id, 'blocked_id' => $peer->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->assertCount(0, app(PersonalExportScope::class)->authoredMessages($user));
    }
}
