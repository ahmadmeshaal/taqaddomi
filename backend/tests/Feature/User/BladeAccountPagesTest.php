<?php

namespace Tests\Feature\User;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BladeAccountPagesTest extends TestCase
{
    use RefreshDatabase;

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
        $this->get('/app/my-trackers/'.$tracker->id)->assertOk()->assertSee('Reading log');
        $this->post('/app/my-trackers/'.$tracker->id.'/entries', ['content' => 'Read a chapter'])->assertRedirect();
        $this->get('/app/my-trackers/'.$tracker->id)->assertOk()->assertSee('Read a chapter');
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
}
