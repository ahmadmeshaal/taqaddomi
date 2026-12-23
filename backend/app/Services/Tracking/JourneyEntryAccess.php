<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Account\AccountAccess;
use App\Services\Account\UserProfiles;
use App\Services\Admin\ModerationContentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class JourneyEntryAccess
{
    public function tracker(int $id, ?User $viewer, bool $public = false): Tracker
    {
        $tracker = Tracker::journeys()->with('user')->findOrFail($id);
        abort_if(app(ModerationContentAccess::class)->restricted($tracker), 404);
        abort_unless(
            (! $public && $viewer?->id === $tracker->user_id && app(AccountAccess::class)->permits($viewer))
            || app(JourneyTrackers::class)->visible($tracker, $viewer), 404
        );

        return $tracker;
    }

    public function visibleTo(Tracker $tracker, ?User $viewer): Builder
    {
        return $this->filterEntries($tracker->entries()->getQuery(), $viewer?->id === $tracker->user_id);
    }

    private function filterEntries(Builder $entries, bool $own): Builder
    {
        $entries->whereNotIn('entries.id', $this->restrictedEntries());

        return $own ? $entries : $entries->shared();
    }

    public function restrictedTrackers(): Builder
    {
        return ModerationAction::query()->select('target_id')->where('target_type', 'tracker')
            ->where('action_type', ModerationContentAccess::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now());
    }

    /** Public profile cards always use the public projection, even for the profile owner. */
    public function loadCardActivity(Collection $trackers, ?User $owner, bool $public = false): void
    {
        if ($trackers->isEmpty()) {
            return;
        }

        $ids = $trackers->modelKeys();
        $restricted = $this->restrictedTrackers()->whereIn('target_id', $ids)->pluck('target_id')->flip();
        $own = ! $public && $owner !== null;
        $shareable = $owner !== null && app(UserProfiles::class)->publiclyVisible($owner, $owner);
        $activity = $this->filterEntries(Entry::query(), $own)
            ->whereIn('tracker_id', $ids)
            ->selectRaw('tracker_id, COUNT(*) AS entry_count, MAX(activity_date) AS last_activity_date')
            ->withCasts(['last_activity_date' => 'date'])
            ->groupBy('tracker_id')->get()->keyBy('tracker_id');

        foreach ($trackers as $tracker) {
            abort_if($owner !== null && $tracker->user_id !== $owner->id, 404);
            $allowed = ! $restricted->has($tracker->id);
            $summary = $activity->get($tracker->id);
            $tracker->entry_count = $allowed ? (int) ($summary?->entry_count ?? 0) : null;
            $tracker->last_activity_date = $allowed ? $summary?->last_activity_date?->toDateString() : null;
            $tracker->can_add_entry = $own && $allowed && $tracker->canAcceptEntries();
            $tracker->can_share_entries = $shareable && $allowed && ! $tracker->isArchived() && $tracker->visibility === 'shared';
        }
    }

    public function restrictedEntries(): Builder
    {
        return ModerationAction::query()->select('target_id')->where('target_type', 'entry')
            ->where('action_type', ModerationContentAccess::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now());
    }
}
