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
    public function tracker(int $id, ?User $viewer): Tracker
    {
        $tracker = Tracker::journeys()->with('user')->findOrFail($id);
        abort_if(app(ModerationContentAccess::class)->restricted($tracker), 404);
        abort_unless(
            ($viewer?->id === $tracker->user_id && app(AccountAccess::class)->permits($viewer))
            || app(JourneyTrackers::class)->visible($tracker, $viewer), 404
        );

        return $tracker;
    }

    public function visibleTo(Tracker $tracker, ?User $viewer): Builder
    {
        $entries = $tracker->entries()->getQuery()->whereNotIn('entries.id', $this->restrictedEntries());

        return $viewer?->id === $tracker->user_id ? $entries : $entries->shared();
    }

    public function restrictedEntries(): Builder
    {
        return ModerationAction::query()->select('target_id')->where('target_type', 'entry')
            ->where('action_type', ModerationContentAccess::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now());
    }
}
