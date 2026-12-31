<?php

namespace App\Providers;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use App\Models\Commerce\Subscription;
use App\Models\Creator\Book;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use App\Models\Messaging\Message;
use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Policies\Admin\AccountAppealPolicy;
use App\Policies\Admin\AdminAccountPolicy;
use App\Policies\Admin\CommercePolicy;
use App\Policies\Admin\CreatorManagementPolicy;
use App\Policies\Admin\MarketplacePolicy;
use App\Policies\Admin\ReportPolicy;
use App\Policies\Admin\SocialModerationPolicy;
use App\Policies\Admin\TrackingModerationPolicy;
use App\Policies\Admin\UserManagementPolicy;
use App\Services\Admin\AdminAuthorizationService;
use App\Session\AdminDatabaseSessionHandler;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->afterResolving(RateLimiter::class, function (RateLimiter $limiter): void {
            $limiter->for('user-auth-read', fn (Request $request) => Limit::perMinute(60)->by((string) $request->ip()));
            $limiter->for('user-profile-write', fn (Request $request) => Limit::perMinute(10)->by((string) ($request->user('web')?->id ?? $request->ip())));
            $limiter->for('user-email-actions', function (Request $request) {
                $email = $request->input('email');
                $identity = $request->user('web')?->id ?? (is_string($email) ? strtolower(trim($email)) : 'invalid');
                $key = hash('sha256', $request->path().'|'.(string) $identity);

                return [Limit::perMinute(1)->by('minute:'.$key), Limit::perHour(5)->by('hour:'.$key), Limit::perDay(10)->by('day:'.$key), Limit::perHour(30)->by('ip:'.$request->ip())];
            });
            $limiter->for('user-register', fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()));
            $limiter->for('user-login', fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()));
            $key = fn (Request $request): string => (string) ($request->user('admin')?->id ?? $request->ip());
            $limiter->for('admin-api', fn (Request $request) => Limit::perMinute(120)->by($key($request)));
            $limiter->for('admin-dashboard', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-user-mutations', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-session-mutations', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-management', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-taxonomy', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-tracking', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-reports', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-appeals', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-creators', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-marketplace', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-commerce', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-ai', fn (Request $request) => Limit::perMinute(60)->by($key($request)));
            $limiter->for('admin-ai-mutations', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-commerce-mutations', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-marketplace-mutations', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-creator-mutations', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-appeal-mutations', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-report-workflows', fn (Request $request) => Limit::perMinute(20)->by($key($request)));
            $limiter->for('admin-report-evidence', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-content-mutations', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-taxonomy-mutations', fn (Request $request) => Limit::perMinute(20)->by($key($request)));
            $limiter->for('admin-management-mutations', fn (Request $request) => Limit::perMinute(10)->by($key($request)));
            $limiter->for('admin-enrollment', fn (Request $request) => Limit::perMinute(20)->by((string) $request->ip()));
            $limiter->for('admin-enrollment-confirm', fn (Request $request) => Limit::perMinutes(15, 5)
                ->by((string) ($request->session()->get('admin_enrollment.invitation_id') ?? $request->ip())));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        require base_path('routes/channels.php');

        Gate::policy(User::class, UserManagementPolicy::class);
        Gate::policy(Post::class, SocialModerationPolicy::class);
        Gate::policy(Comment::class, SocialModerationPolicy::class);
        Gate::policy(Tracker::class, TrackingModerationPolicy::class);
        Gate::policy(Entry::class, TrackingModerationPolicy::class);
        Gate::policy(Admin::class, AdminAccountPolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        Gate::policy(AccountAppeal::class, AccountAppealPolicy::class);
        Gate::policy(CreatorApplication::class, CreatorManagementPolicy::class);
        Gate::policy(CreatorProfile::class, CreatorManagementPolicy::class);
        Gate::policy(Plan::class, CommercePolicy::class);
        Gate::policy(Subscription::class, CommercePolicy::class);
        foreach ([Book::class, Product::class, ProductVersion::class, Purchase::class] as $marketplaceModel) {
            Gate::policy($marketplaceModel, MarketplacePolicy::class);
        }
        Event::listen(Login::class, function (Login $event): void {
            if ($event->guard === 'web' && $event->user instanceof User && request()->hasSession()) {
                request()->session()->put('user_auth_version', $event->user->auth_version ?? 1);
            }
        });

        $this->app['session']->extend('admin_database', fn ($app) => new AdminDatabaseSessionHandler(
            $app['db']->connection($app['config']->get('session.connection')),
            'admin_sessions',
            (int) $app['config']->get('session.lifetime'),
            $app,
        ));

        foreach (array_keys(config('admin_permissions')) as $permission) {
            Gate::define($permission, fn ($actor): bool => $actor instanceof Admin
                && app(AdminAuthorizationService::class)->hasPermission($actor, $permission));
        }

        Relation::morphMap([
            'user' => User::class,
            'tracker' => Tracker::class,
            'entry' => Entry::class,
            'post' => Post::class,
            'comment' => Comment::class,
            'message' => Message::class,
            'creator_profile' => CreatorProfile::class,
            'product' => Product::class,
            'product_version' => ProductVersion::class,
            'book' => Book::class,
            'admin' => Admin::class,
        ]);
    }
}
