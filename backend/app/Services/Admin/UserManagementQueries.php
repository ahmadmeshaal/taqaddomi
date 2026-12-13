<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Commerce\Subscription;
use App\Models\Moderation\ModerationAction;
use App\Services\Account\AccountAccess;
use App\Services\Admin\Dashboard\AnalyticsPeriod;
use App\Services\Admin\Dashboard\AnalyticsQuery;
use App\Services\Admin\Dashboard\OperationalAnalytics;
use App\Services\Admin\Dashboard\ProgressAnalytics;
use App\Services\Admin\Dashboard\RestrictedAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserManagementQueries
{
    public function __construct(
        private AccountAccess $accounts,
        private OperationalAnalytics $operational,
        private ProgressAnalytics $progress,
        private RestrictedAnalytics $subscriptions,
    ) {}

    public function listing(Admin $actor, array $filters): array
    {
        $creator = Gate::forUser($actor)->allows('creators.view');
        $commercial = Gate::forUser($actor)->allows(['plans.view', 'subscriptions.view']);
        abort_if(array_key_exists('is_creator', $filters) && ! $creator, 403);
        abort_if(isset($filters['plan']) && ! $commercial, 403);

        $query = User::query()->select(['id', 'full_name', 'username', 'account_status', 'account_visibility', 'email_verified_at', 'created_at']);
        if ($creator) {
            $query->withExists(['creatorProfile as is_creator' => fn (Builder $profile) => $profile->where('status', 'active')]);
        }
        if (isset($filters['search'])) {
            $search = $filters['search'];
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(function (Builder $matches) use ($actor, $search, $like) {
                $matches->whereRaw("username LIKE ? ESCAPE '!'", [$like])->orWhereRaw("full_name LIKE ? ESCAPE '!'", [$like]);
                if ($id = filter_var($search, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                    $matches->orWhere('id', $id);
                }
                if ($actor->isSuperAdmin() && filter_var($search, FILTER_VALIDATE_EMAIL)) {
                    $matches->orWhere('email', $search);
                }
            });
        }
        foreach (['status' => 'account_status', 'account_visibility' => 'account_visibility'] as $parameter => $column) {
            if (isset($filters[$parameter])) {
                $query->where($column, $filters[$parameter]);
            }
        }
        if (array_key_exists('email_verified', $filters)) {
            $query->whereNull('email_verified_at', not: (bool) $filters['email_verified']);
        }
        if (array_key_exists('is_creator', $filters)) {
            $query->has('creatorProfile', $filters['is_creator'] ? '>=' : '<', 1,
                callback: fn (Builder $profile) => $profile->where('status', 'active'));
        }
        if (isset($filters['age_group'])) {
            $this->ageGroup($query, $filters['age_group']);
        }
        if (isset($filters['plan'])) {
            $now = CarbonImmutable::now(AnalyticsPeriod::platformTimezone());
            $premium = $this->subscriptions->eligiblePremium($now)->select('subscriptions.user_id');
            $query->where('users.account_status', 'active')->whereIn('users.id', $premium, not: $filters['plan'] === 'free');
        }

        $this->dates($query, 'registered_from', 'registered_to', $filters);
        $sort = $filters['sort_by'] ?? 'created_at';
        $direction = $filters['sort_direction'] ?? 'desc';
        $query->orderBy($sort, $direction);
        if ($sort !== 'id') {
            $query->orderBy('id', $direction);
        }

        return $this->page($query->paginate((int) ($filters['per_page'] ?? 20)), fn (User $user) => $this->account($user)
            + ($creator ? ['is_creator' => (bool) $user->is_creator] : []));
    }

    public function statistics(AnalyticsPeriod $period): array
    {
        $actions = $this->accounts->effectiveActions()->whereIn('target_id', User::query()->select('id'));

        return $this->operational->users($period) + [
            'effective_temporary_restrictions' => (clone $actions)->where('action_type', AccountAccess::SUSPENSION)->distinct()->count('target_id'),
            'effective_permanent_restrictions' => $actions->where('action_type', AccountAccess::BAN)->distinct()->count('target_id'),
            'period' => $period->metadata(), 'is_partial_period' => $period->end->lt($period->calendarEnd),
        ];
    }

    public function detail(Admin $actor, User $user, AnalyticsPeriod $period): array
    {
        $action = $this->accounts->effectiveRestriction($user);
        $result = [
            'account' => $this->account($user) + ['effective_account_status' => $this->accounts->status($user)],
            'moderation_summary' => [
                'active_restriction' => $action !== null,
                'restriction_type' => $action?->action_type, 'restriction_ends_at' => $action?->ends_at?->utc()->toIso8601String(),
            ],
            'restricted_sections' => [],
        ];
        $gate = Gate::forUser($actor);
        if ($user->isAdult() && $gate->allows('creators.view')) {
            $result['creator_summary'] = $user->creatorProfile()->first(['status', 'approved_at'])?->only(['status', 'approved_at']);
        } else {
            $result['restricted_sections'][] = 'creator_summary';
        }
        if ($user->isAdult() && $gate->allows(['plans.view', 'subscriptions.view'])) {
            $result['subscription_summary'] = [
                'effective_records' => Subscription::query()->effectiveAt($period->now->utc())->where('user_id', $user->id)->count(),
                'premium_eligible' => $this->subscriptions->eligiblePremium($period->now)->where('subscriptions.user_id', $user->id)->exists(),
            ];
        } else {
            $result['restricted_sections'][] = 'subscription_summary';
        }

        return $result;
    }

    public function activity(User $user, AnalyticsPeriod $period): array
    {
        $entries = DB::table('entries')->whereNull('entries.deleted_at')->join('trackers', 'trackers.id', '=', 'entries.tracker_id')->where('trackers.user_id', $user->id);
        $result = $this->progress->trackerCounts($user->id) + ['total_entries' => $entries->count()];
        if (! $user->isAdult()) {
            return $result + ['period_activity' => ['available' => false, 'reason' => 'AGE_PRIVACY_RESTRICTION']];
        }

        $posts = $this->operational->publishedPosts();

        return $result + [
            'entries_in_period' => AnalyticsQuery::inPeriod($entries, 'entries.created_at', $period)->count(),
            'period' => $period->metadata(),
            'published_posts' => (clone $posts)->where('posts.user_id', $user->id)->count(),
            'surviving_comments' => DB::table('comments')->where('user_id', $user->id)->whereNull('deleted_at')
                ->whereIn('post_id', $posts->select('posts.id'))->count(),
            'accepted_followers' => DB::table('user_follows')->where('following_id', $user->id)->where('status', 'accepted')->count(),
            'accepted_following' => DB::table('user_follows')->where('follower_id', $user->id)->where('status', 'accepted')->count(),
            'last_login' => ['available' => false, 'reason' => 'NO_RELIABLE_USER_LOGIN_LEDGER'],
        ];
    }

    public function history(Admin $actor, User $user, array $filters): array
    {
        $query = $this->accounts->actions($user)->with('admin:id,role');
        foreach (['status', 'action_type'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        $this->dates($query, 'from', 'to', $filters);
        $reports = Gate::forUser($actor)->allows('reports.view');
        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 20));

        return $this->page($rows, fn (ModerationAction $action) => [
            'id' => $action->id, 'action_type' => $action->action_type, 'status' => $action->status,
            'reason' => $action->reason, 'revocation_reason' => $action->revocation_reason,
            'starts_at' => $action->starts_at?->utc()->toIso8601String(), 'ends_at' => $action->ends_at?->utc()->toIso8601String(),
            'revoked_at' => $action->revoked_at?->utc()->toIso8601String(), 'administrator' => $action->admin?->only(['id', 'role']),
        ] + ($reports ? ['report_id' => $action->report_id] : []));
    }

    private function ageGroup(Builder $query, string $group): void
    {
        $today = today();
        $cutoff = $today->copy()->subYearsNoOverflow(18);
        if ($today->format('m-d') === '02-28' && ! $today->isLeapYear() && $cutoff->isLeapYear()) {
            $cutoff->addDay();
        }
        match ($group) {
            'unknown' => $query->whereNull('date_of_birth'),
            'adult' => $query->where('date_of_birth', '<=', $cutoff->toDateString()),
            'minor' => $query->where('date_of_birth', '>', $cutoff->toDateString()),
        };
    }

    private function dates(Builder $query, string $from, string $to, array $filters): void
    {
        if (! isset($filters[$from]) && ! isset($filters[$to])) {
            return;
        }
        $zone = AnalyticsPeriod::platformTimezone();
        if (isset($filters[$from])) {
            $query->where('created_at', '>=', CarbonImmutable::parse($filters[$from], $zone)->startOfDay()->utc());
        }
        if (isset($filters[$to])) {
            $query->where('created_at', '<', CarbonImmutable::parse($filters[$to], $zone)->startOfDay()->addDay()->utc());
        }
    }

    private function account(User $user): array
    {
        return [
            'id' => $user->id, 'full_name' => $user->full_name, 'username' => $user->username,
            'account_status' => $user->account_status, 'email_verified' => $user->email_verified_at !== null,
            'account_visibility' => $user->account_visibility, 'registered_at' => $user->created_at?->utc()->toIso8601String(),
        ];
    }

    private function page(LengthAwarePaginator $rows, callable $item): array
    {
        return [
            'items' => $rows->getCollection()->map($item)->all(),
            'pagination' => ['current_page' => $rows->currentPage(), 'per_page' => $rows->perPage(),
                'total' => $rows->total(), 'last_page' => $rows->lastPage()],
        ];
    }
}
