<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Account\AccountAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ModerationContentAccess
{
    public const RESTRICTION = 'restrict_distribution';

    public function actions(string $type, int $id)
    {
        return ModerationAction::query()->where('target_type', $type)->where('target_id', $id);
    }

    public function restricted(Tracker|Entry|Post|Comment $resource): bool
    {
        if ($resource instanceof Post) {
            return ! app(AccountAccess::class)->permits($resource->author)
                || $this->directlyRestricted($resource)
                || ($resource->entry_id !== null && ($resource->entry === null || $this->restricted($resource->entry)));
        }
        if ($resource instanceof Comment) {
            $parent = $resource->parent_id ? $resource->parent()->withTrashed()->first() : null;

            return $resource->author === null || ! app(AccountAccess::class)->permits($resource->author)
                || ! $this->validComment($resource) || $this->restricted($resource->post)
                || $this->directlyRestricted($resource)
                || ($parent !== null && ($this->directlyRestricted($parent)
                    || (! $parent->trashed() && ($parent->author === null || ! app(AccountAccess::class)->permits($parent->author)))));
        }
        $tracker = $resource instanceof Entry ? $resource->tracker : $resource;

        return ! app(AccountAccess::class)->permits($tracker->user)
            || $this->actions('tracker', $tracker->id)->where('action_type', self::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now())->exists()
            || ($resource instanceof Entry && $this->actions('entry', $resource->id)->where('action_type', self::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now())->exists());
    }

    public function publicContent(Tracker|Entry|Post|Comment $resource): bool
    {
        return $this->publicVisibility($resource) && ! $this->restricted($resource);
    }

    public function publicVisibility(Tracker|Entry|Post|Comment $resource): bool
    {
        if ($resource instanceof Post) {
            return $this->publicAuthor($resource->author) && $resource->status === 'published' && $resource->visibility === 'public'
                && $resource->published_at !== null && $resource->published_at->lte(now()) && $resource->unpublished_at === null
                && ($resource->entry_id === null || ($resource->entry !== null
                    && $resource->user_id === $resource->entry->tracker->user_id && $this->publicVisibility($resource->entry)));
        }
        if ($resource instanceof Comment) {
            if (! $this->validComment($resource) || $resource->trashed() || ! $this->publicAuthor($resource->author)
                || ! $this->publicVisibility($resource->post)) {
                return false;
            }
            $parent = $resource->parent_id ? $resource->parent()->withTrashed()->first() : null;

            return $parent === null || $parent->trashed() || $this->publicAuthor($parent->author);
        }
        $tracker = $resource instanceof Entry ? $resource->tracker : $resource;
        $owner = $tracker->user;

        return $owner->isAdult() && ! $owner->isPrivate() && $owner->account_visibility === 'public'
            && app(AccountAccess::class)->permits($owner)
            && $tracker->visibility === 'shared'
            && (! $resource instanceof Entry || $resource->visibility === 'shared');
    }

    public function report(Request $request, Tracker|Entry|Post|Comment $resource, bool $lock = false): ?Report
    {
        if (! $request->filled('report_id')) {
            return null;
        }
        $actor = $request->user('admin');
        $type = $this->type($resource);
        abort_if($resource instanceof Comment && ! $this->validComment($resource), 404);
        Gate::forUser($actor)->authorize($this->permissionPrefix($type).'.moderate');
        Gate::forUser($actor)->authorize('reports.view');
        Gate::forUser($actor)->authorize('reports.review');
        $query = Report::query()->where('reportable_type', $type)->where('reportable_id', $resource->id)
            ->where('status', 'under_review')->whereNull('resolved_at')
            ->where('assigned_to_admin_id', $actor->id);
        $report = ($lock ? $query->lockForUpdate() : $query)->find($request->integer('report_id'));
        abort_unless($report, 404);
        app(ReportAccess::class)->reviewer($actor, $report);

        return $report;
    }

    public function level(Request $request, Tracker|Entry|Post|Comment $resource, bool $audit = true): string
    {
        if ($resource instanceof Comment && ($resource->trashed() || ! $this->validComment($resource))) {
            if ($request->filled('report_id')) {
                $this->report($request, $resource, true);
            }

            return 'metadata_only';
        }
        if ($report = $this->report($request, $resource, true)) {
            if ($audit) {
                AuditLog::forceCreate(['actor_id' => $request->user('admin')->id,
                    'action' => $this->type($resource).'.private_content_inspected',
                    'target_type' => $this->type($resource), 'target_id' => $resource->id,
                    'after_data' => ['report_id' => $report->id], 'occurred_at' => now()]);
            }

            return 'report_scoped_content';
        }

        return $this->publicContent($resource) ? 'public_content' : 'metadata_only';
    }

    public function linkedPostEligible(Post $post): bool
    {
        return $post->entry_id !== null && $this->publicContent($post);
    }

    public function type(Tracker|Entry|Post|Comment $resource): string
    {
        return match (true) {
            $resource instanceof Tracker => 'tracker', $resource instanceof Entry => 'entry',
            $resource instanceof Post => 'post', default => 'comment'
        };
    }

    public function permissionPrefix(string $type): string
    {
        return match ($type) {
            'tracker' => 'trackers', 'entry' => 'entries', 'post' => 'posts', 'comment' => 'comments'
        };
    }

    public function directlyRestricted(Tracker|Entry|Post|Comment $resource): bool
    {
        return $this->actions($this->type($resource), $resource->id)->where('action_type', self::RESTRICTION)
            ->whereNull('revoked_at')->effectiveAt(now())->exists();
    }

    public function validComment(Comment $comment): bool
    {
        if ($comment->post === null) {
            return false;
        }
        if ($comment->parent_id === null) {
            return true;
        }
        $parent = $comment->parent()->withTrashed()->first();

        return $parent !== null && $parent->id !== $comment->id && $parent->post_id === $comment->post_id && $parent->parent_id === null;
    }

    public function publicAuthor(?User $user): bool
    {
        return $user !== null && $user->isAdult() && $user->account_visibility === 'public'
            && app(AccountAccess::class)->permits($user);
    }
}
