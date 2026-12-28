<?php

namespace App\Services\Admin\Dashboard;

use App\Models\Moderation\ModerationAction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class OperationalAnalytics
{
    public function users(AnalyticsPeriod $period, bool $details = false): array
    {
        $users = DB::table('users');
        $comparison = AnalyticsQuery::compare($users, 'created_at', $period);
        $counts = AnalyticsQuery::counts($users, [
            'active_status' => "account_status = 'active'", 'suspended' => "account_status = 'suspended'",
            'banned' => "account_status = 'banned'", 'deactivated' => "account_status = 'deactivated'",
            'pending_deletion' => "account_status = 'pending_deletion'",
            'verified_email' => 'email_verified_at IS NOT NULL', 'unverified_email' => 'email_verified_at IS NULL',
        ]);
        $result = $counts + [
            'new_registrations' => $comparison['current'], 'registration_comparison' => $comparison,
            'behavioral_active_users' => ['available' => false, 'reason' => 'NO_HISTORICAL_VISIT_EVENTS'],
        ];
        if ($details) {
            $result['series'] = AnalyticsQuery::series($users, 'created_at', $period, ['registrations' => 'COUNT(*)']);
            $result['status_distribution'] = AnalyticsQuery::distribution($users, 'account_status', 'status');
        }

        return $result;
    }

    public function engagement(AnalyticsPeriod $period, bool $details = false): array
    {
        $posts = $this->publishedPosts();
        $comments = DB::table('comments')->joinSub((clone $posts)->select('posts.id'), 'visible_posts', 'visible_posts.id', '=', 'comments.post_id')
            ->whereNull('comments.deleted_at');
        $reactions = DB::table('reactions')->joinSub((clone $posts)->select('posts.id'), 'visible_posts', 'visible_posts.id', '=', 'reactions.post_id');
        $follows = DB::table('user_follows')->where('status', 'accepted');
        $existingComments = AnalyticsQuery::inPeriod($comments, 'comments.created_at', $period);
        $existingReactions = AnalyticsQuery::inPeriod($reactions, 'reactions.created_at', $period);

        $summary = [
            'published_posts' => $posts->count(),
            'published_posts_in_period' => AnalyticsQuery::inPeriod($posts, 'posts.published_at', $period)->count(),
            'comments' => $comments->count(), 'comments_in_period' => $existingComments->count(),
            'reactions' => $reactions->count(), 'reactions_in_period' => $existingReactions->count(),
            'accepted_user_follows' => $follows->count(),
        ];
        if (! $details) {
            return $summary;
        }

        $trackerFollows = DB::table('tracker_follows');
        $saves = DB::table('saved_posts')->joinSub((clone $posts)->select('posts.id'), 'visible_posts', 'visible_posts.id', '=', 'saved_posts.post_id');
        $publishedInPeriod = AnalyticsQuery::inPeriod($posts, 'posts.published_at', $period);
        $participants = $publishedInPeriod->select('posts.user_id AS actor_id')->union($existingComments->select('comments.user_id'))
            ->union($existingReactions->select('reactions.user_id'))
            ->union(AnalyticsQuery::inPeriod($trackerFollows, 'created_at', $period)->select('user_id'))
            ->union(AnalyticsQuery::inPeriod($saves, 'saved_posts.created_at', $period)->select('saved_posts.user_id'))
            ->union(AnalyticsQuery::inPeriod($follows, 'accepted_at', $period)->select('follower_id'));

        return ['summary' => $summary + [
            'standalone_posts' => (clone $posts)->whereNull('posts.entry_id')->count(),
            'entry_linked_posts' => (clone $posts)->whereNotNull('posts.entry_id')->count(),
            'tracker_follows' => $trackerFollows->count(), 'saved_posts' => $saves->count(),
            'identifiable_participants_in_period' => DB::query()->fromSub($participants, 'participants')->whereNotNull('actor_id')->count(),
        ], 'publication_comparison' => AnalyticsQuery::compare($posts, 'posts.published_at', $period), 'series' => [
            'posts' => AnalyticsQuery::series($posts, 'posts.published_at', $period),
            'comments' => AnalyticsQuery::series($comments, 'comments.created_at', $period),
            'reactions' => AnalyticsQuery::series($reactions, 'reactions.created_at', $period),
        ], 'reaction_type_distribution' => AnalyticsQuery::distribution($reactions, 'reactions.type', 'type'),
            'messaging' => ['available' => false, 'reason' => 'NO_REGISTERED_MESSAGING_ANALYTICS_PERMISSION'],
        ];
    }

    public function publishedPosts(): Builder
    {
        return DB::table('posts')->leftJoin('entries', 'entries.id', '=', 'posts.entry_id')
            ->leftJoin('trackers', 'trackers.id', '=', 'entries.tracker_id')
            ->where('posts.status', 'published')
            ->where('posts.visibility', 'public')
            ->where(fn (Builder $q) => $q->whereNull('posts.entry_id')
                ->orWhere(fn (Builder $linked) => $linked->where('entries.visibility', 'shared')->where('trackers.visibility', 'shared')));
    }

    public function moderation(AnalyticsPeriod $period, array $grants, bool $details = false): array
    {
        $reports = DB::table('reports');
        $counts = AnalyticsQuery::counts($reports, [
            'pending_reports' => "status = 'pending'", 'under_review_reports' => "status = 'under_review'",
            'resolved_reports' => "status = 'resolved'", 'dismissed_reports' => "status = 'dismissed'",
            'urgent_reports' => "priority = 'urgent' AND status IN ('pending', 'under_review')",
            'unassigned_reports' => "assigned_to_admin_id IS NULL AND status IN ('pending', 'under_review')",
            'escalated_reports' => "escalated_at IS NOT NULL AND status IN ('pending', 'under_review')",
        ]);
        if (in_array('appeals.view', $grants, true)) {
            $counts['pending_appeals'] = DB::table('account_appeals')->where('status', 'pending')->count();
        }
        if (! $details) {
            return array_intersect_key($counts, array_flip(['pending_reports', 'under_review_reports', 'urgent_reports', 'unassigned_reports', 'escalated_reports', 'pending_appeals']));
        }

        $cohort = AnalyticsQuery::inPeriod($reports, 'created_at', $period);
        $count = $cohort->count();
        $resolved = (clone $cohort)->where('status', 'resolved')->whereColumn('resolved_at', '>=', 'created_at')
            ->where('resolved_at', '<=', $period->now->utc());
        $seconds = DB::connection()->getDriverName() === 'sqlite'
            ? '(julianday(resolved_at) - julianday(created_at)) * 86400'
            : 'TIMESTAMPDIFF(SECOND, created_at, resolved_at)';
        $average = (clone $resolved)->selectRaw("AVG($seconds) AS average_seconds")->first()->average_seconds;
        $actions = ModerationAction::query()->effectiveAt($period->now->utc())->whereNull('revoked_at');
        if (in_array('moderation.actions.view', $grants, true)) {
            $canSeeBans = in_array('users.ban', $grants, true);
            $temporary = (clone $actions)->where('action_type', '<>', 'ban_account');
            $counts['active_moderation_actions'] = $canSeeBans ? $actions->count() : $temporary->count();
            $counts['temporary_restrictions'] = $temporary->whereNotNull('ends_at')->count();
            if ($canSeeBans) {
                $counts['permanent_bans'] = $actions->where('action_type', 'ban_account')->count();
            }
        }

        // Normalize unrecognized reasons so legacy free text cannot become an analytics label.
        $reasonCodes = ['spam', 'harassment', 'hate_speech', 'violence', 'nudity', 'scam', 'privacy', 'other'];
        $placeholders = implode(', ', array_fill(0, count($reasonCodes), '?'));
        $safeReasons = (clone $cohort)->selectRaw("CASE WHEN reason IN ($placeholders) THEN reason ELSE 'other' END AS reason", $reasonCodes);
        $reasonDistribution = AnalyticsQuery::distribution(DB::query()->fromSub($safeReasons, 'reason_codes'), 'reason', 'reason');

        return $counts + [
            'recorded_closure_events' => DB::table('audit_logs')->where('target_type', 'report')->whereIn('action', ['report.resolve', 'report.dismiss'])
                ->where('occurred_at', '>=', $period->start->utc())->where('occurred_at', '<', $period->end->utc())->count(),
            'new_reports' => $count, 'resolution_rate' => AnalyticsQuery::rate($resolved->count(), $count),
            'average_resolution_time_hours' => $average === null ? null : round((float) $average / 3600, 2),
            'report_comparison' => AnalyticsQuery::compare($reports, 'created_at', $period),
            'reason_distribution' => $reasonDistribution,
            'reportable_type_distribution' => AnalyticsQuery::distribution($cohort, 'reportable_type', 'type'),
            'series' => AnalyticsQuery::series($reports, 'created_at', $period),
        ];
    }
}
