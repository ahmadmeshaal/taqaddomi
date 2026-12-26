<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Tracker;
use App\Services\Account\AccountAccess;
use App\Services\Admin\ModerationContentAccess;
use Illuminate\Database\Eloquent\Builder;

class JourneyEntryAccess
{
    public function tracker(int $id, ?User $viewer, bool $public = false, bool $journeyOnly = false): Tracker
    {
        $tracker = Tracker::query()->whereIn('type', $journeyOnly ? ['journey'] : ['journey', 'habit'])
            ->with('user')->findOrFail($id);
        abort_if(app(ModerationContentAccess::class)->restricted($tracker), 404);
        abort_unless(
            (! $public && $viewer?->id === $tracker->user_id && app(AccountAccess::class)->permits($viewer))
            || app(ManageTrackers::class)->visible($tracker, $viewer), 404
        );

        return $tracker;
    }

    public function visibleTo(Tracker $tracker, ?User $viewer, bool $public = false): Builder
    {
        return $this->scopeEntries($tracker->entries()->getQuery(), $public || $viewer?->id !== $tracker->user_id);
    }

    public function scopeEntries(Builder $entries, bool $public): Builder
    {
        return $entries->whereNotIn('entries.id', $this->restrictedEntries())
            ->when($public, fn (Builder $query) => $query->shared()->where('is_habit_check_in', false));
    }

    public function restrictedEntries(): Builder
    {
        return $this->restrictedTargets('entry');
    }

    public function restrictedTargets(string $type): Builder
    {
        return ModerationAction::query()->select('target_id')->where('target_type', $type)
            ->where('action_type', ModerationContentAccess::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now());
    }
}
