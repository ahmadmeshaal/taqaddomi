<?php

namespace App\Services\Admin;

use App\Models\Admin\AuditLog;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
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

    public function restricted(Tracker|Entry $resource): bool
    {
        $tracker = $resource instanceof Entry ? $resource->tracker : $resource;

        return ! app(AccountAccess::class)->permits($tracker->user)
            || $this->actions('tracker', $tracker->id)->where('action_type', self::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now())->exists()
            || ($resource instanceof Entry && $this->actions('entry', $resource->id)->where('action_type', self::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now())->exists());
    }

    public function publicContent(Tracker|Entry $resource): bool
    {
        return $this->publicVisibility($resource) && ! $this->restricted($resource);
    }

    public function publicVisibility(Tracker|Entry $resource): bool
    {
        $tracker = $resource instanceof Entry ? $resource->tracker : $resource;
        $owner = $tracker->user;

        return $owner->isAdult() && ! $owner->isPrivate() && $owner->account_visibility === 'public'
            && app(AccountAccess::class)->permits($owner)
            && $tracker->visibility === 'shared'
            && (! $resource instanceof Entry || $resource->visibility === 'shared');
    }

    public function report(Request $request, Tracker|Entry $resource, bool $lock = false): ?Report
    {
        if (! $request->filled('report_id')) {
            return null;
        }
        $actor = $request->user('admin');
        $type = $resource instanceof Entry ? 'entry' : 'tracker';
        Gate::forUser($actor)->authorize($type === 'entry' ? 'entries.moderate' : 'trackers.moderate');
        Gate::forUser($actor)->authorize('reports.view');
        Gate::forUser($actor)->authorize('reports.review');
        $query = Report::query()->where('reportable_type', $type)->where('reportable_id', $resource->id)
            ->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at')
            ->where(fn ($q) => $q->whereNull('reviewed_by')->orWhere('reviewed_by', $actor->id));
        $report = ($lock ? $query->lockForUpdate() : $query)->find($request->integer('report_id'));
        abort_unless($report, 404);

        return $report;
    }

    public function level(Request $request, Tracker|Entry $resource, bool $audit = true): string
    {
        if ($report = $this->report($request, $resource, true)) {
            if ($audit) {
                AuditLog::forceCreate(['actor_id' => $request->user('admin')->id,
                    'action' => ($resource instanceof Entry ? 'entry' : 'tracker').'.private_content_inspected',
                    'target_type' => $resource instanceof Entry ? 'entry' : 'tracker', 'target_id' => $resource->id,
                    'after_data' => ['report_id' => $report->id], 'occurred_at' => now()]);
            }

            return 'report_scoped_content';
        }

        return $this->publicContent($resource) ? 'public_content' : 'metadata_only';
    }

    public function linkedPostEligible(Post $post): bool
    {
        return $post->entry_id !== null && $post->entry !== null && $this->publicContent($post->entry)
            && ! $this->actions('post', $post->id)->whereNull('revoked_at')->effectiveAt(now())->exists()
            && $post->user_id === $post->entry->tracker->user_id
            && $post->published_at !== null && $post->published_at->lte(now()) && $post->unpublished_at === null;
    }
}
