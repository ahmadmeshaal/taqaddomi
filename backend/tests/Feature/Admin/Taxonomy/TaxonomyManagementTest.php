<?php

namespace Tests\Feature\Admin\Taxonomy;

use App\Models\Admin\AuditLog;
use App\Models\Tracking\Category;
use App\Models\Tracking\Tag;
use App\Models\Tracking\Tracker;
use App\Services\Admin\TaxonomyManagement;
use Database\Seeders\Core\CategorySeeder;
use Database\Seeders\Core\TagSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\Auth\AdminAuthTestCase;

class TaxonomyManagementTest extends AdminAuthTestCase
{
    public function test_both_taxonomies_support_all_routes_with_stable_slugs_and_idempotent_lifecycle(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        foreach (['categories', 'tags'] as $kind) {
            $payload = $kind === 'categories' ? ['name_ar' => 'البرمجة', 'name_en' => 'Programming', 'icon' => 'code'] : ['name' => '  Laravel   Development  '];
            $created = $this->adminRequest('POST', $kind, $login, $payload)->assertCreated();
            $id = $created->json('data.id');
            $slug = $created->json('data.slug');
            $this->adminRequest('POST', $kind, $login, $payload)->assertUnprocessable();
            $this->adminRequest('GET', $kind.'?search='.urlencode($kind === 'categories' ? 'البرمجة' : 'Laravel'), $login)
                ->assertOk()->assertJsonPath('data.pagination.total', 1);
            $this->adminRequest('GET', $kind.'/statistics', $login)->assertOk()->assertJsonPath('data.total_'.$kind, 1);
            $this->adminRequest('GET', $kind.'/'.$id, $login)->assertOk()->assertJsonPath('data.trackers_count', 0);
            $update = $kind === 'categories' ? ['name_en' => 'New Name'] : ['name' => 'New Name'];
            $this->adminRequest('PATCH', $kind.'/'.$id, $login, $update)->assertOk()->assertJsonPath('data.slug', $slug);
            $this->adminRequest('PATCH', $kind.'/'.$id, $login, ['slug' => 'changed'])->assertUnprocessable();
            $this->adminRequest('POST', $kind.'/'.$id.'/deactivate', $login)->assertOk()->assertJsonPath('data.is_active', false);
            $count = AuditLog::query()->count();
            $this->adminRequest('POST', $kind.'/'.$id.'/deactivate', $login)->assertOk();
            $this->assertSame($count, AuditLog::query()->count());
            $this->adminRequest('POST', $kind.'/'.$id.'/activate', $login)->assertOk()->assertJsonPath('data.is_active', true);
            $this->adminRequest('GET', $kind.'?per_page=101', $login)->assertUnprocessable();
            $this->adminRequest('GET', $kind.'?sort_by=password', $login)->assertUnprocessable();
            $this->adminRequest('GET', $kind.'/999999', $login)->assertNotFound();
        }
    }

    public function test_deactivation_preserves_relationships_and_statistics_do_not_multiply(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        $category = Category::factory()->create();
        $tag = Tag::factory()->create();
        $tracker = Tracker::factory()->create(['category_id' => $category->id]);
        $tracker->tags()->attach($tag);
        $category->interestedUsers()->attach($tracker->user_id);
        $this->adminRequest('POST', 'categories/'.$category->id.'/deactivate', $login)->assertOk();
        $this->adminRequest('POST', 'tags/'.$tag->id.'/deactivate', $login)->assertOk();
        $this->assertSame($category->id, $tracker->fresh()->category_id);
        $this->assertSame(1, DB::table('tracker_tags')->count());
        $this->assertSame(1, DB::table('user_interests')->count());
        $this->assertFalse(Category::active()->whereKey($category->id)->exists());
        $this->assertFalse(Tag::active()->whereKey($tag->id)->exists());
        $this->adminRequest('GET', 'categories/'.$category->id, $login)->assertOk()
            ->assertJsonPath('data.trackers_count', 1)->assertJsonPath('data.interested_users_count', 1);
        $this->adminRequest('GET', 'tags/statistics', $login)->assertOk()->assertJsonPath('data.tagged_trackers', 1)
            ->assertJsonPath('data.tracker_tag_associations', 1);
    }

    public function test_validation_csrf_and_audit_rollback_protect_both_resources(): void
    {
        [$admin, , $codes] = $this->createAdminWithTotp();
        $login = $this->authenticate($admin, $codes[0]);
        $this->adminRequest('POST', 'categories', $login, ['name_ar' => 'اسم', 'name_en' => 'Name', 'icon' => '<svg>'])->assertUnprocessable();
        $this->adminRequest('POST', 'tags', $login, ['name' => ' '])->assertUnprocessable();
        foreach (['categories' => Category::factory()->create(), 'tags' => Tag::factory()->create()] as $kind => $model) {
            AuditLog::creating(fn () => throw new \RuntimeException('Forced audit failure'));
            try {
                $this->adminRequest('POST', $kind.'/'.$model->id.'/deactivate', $login)->assertStatus(500);
            } finally {
                AuditLog::flushEventListeners();
            }
            $this->assertTrue($model->fresh()->is_active);
        }
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        foreach (['categories', 'tags'] as $kind) {
            $this->call('POST', '/api/v1/admin/'.$kind.'/1/deactivate', cookies: [self::ADMIN_COOKIE => $login->getCookie(self::ADMIN_COOKIE, false)->getValue()],
                server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'invalid'])->assertStatus(419);
        }
    }

    public function test_guest_and_pending_sessions_cannot_read_taxonomy(): void
    {
        foreach (['categories', 'tags'] as $kind) {
            $this->adminRequest('GET', $kind)->assertUnauthorized();
        }
        [$admin] = $this->createAdminWithTotp();
        $pending = $this->beginLogin($admin);
        $this->adminRequest('GET', 'categories', $pending)->assertUnauthorized();
        $this->adminRequest('GET', 'tags', $pending)->assertUnauthorized();
    }

    public function test_seeders_preserve_edits_and_listing_query_count_is_bounded(): void
    {
        $this->seed(CategorySeeder::class);
        $this->seed(TagSeeder::class);
        Category::where('slug', 'programming')->update(['name_en' => 'Managed Name', 'is_active' => false]);
        Tag::where('slug', 'laravel')->update(['name' => 'Managed Tag', 'is_active' => false]);
        $this->seed(CategorySeeder::class);
        $this->seed(TagSeeder::class);
        $this->assertDatabaseHas('categories', ['slug' => 'programming', 'name_en' => 'Managed Name', 'is_active' => false]);
        $this->assertDatabaseHas('tags', ['slug' => 'laravel', 'name' => 'Managed Tag', 'is_active' => false]);
        DB::enableQueryLog();
        app(TaxonomyManagement::class)->query('categories')->limit(20)->get();
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
    }
}
