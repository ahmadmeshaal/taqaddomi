<?php

namespace App\Services\Social;

use App\Models\Account\User;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Account\UserProfiles;
use App\Services\Tracking\JourneyEntryAccess;
use Illuminate\Database\Eloquent\Builder;

class PostSources
{
    public function __construct(private JourneyEntryAccess $entries, private UserProfiles $profiles) {}

    public function sharedEntries(?int $owner = null): Builder
    {
        return Entry::query()->shared()->where('is_habit_check_in', false)
            ->whereNotIn('entries.id', $this->entries->restrictedEntries())
            ->whereHas('tracker', fn (Builder $trackers) => $trackers
                ->when($owner === null, fn (Builder $query) => $query->whereColumn('trackers.user_id', 'posts.user_id'),
                    fn (Builder $query) => $query->where('user_id', $owner))
                ->whereIn('type', ['journey', 'habit'])->whereIn('status', ['active', 'completed'])->shared()->notArchived()
                ->whereNotIn('trackers.id', $this->entries->restrictedTargets('tracker')));
    }

    public function ownedShared(int $entry, User $owner, bool $lock = false): Entry
    {
        abort_unless($this->profiles->publiclyVisible($owner), 404);
        if ($lock) {
            $tracker = Entry::whereKey($entry)->value('tracker_id');
            Tracker::where('user_id', $owner->id)->lockForUpdate()->findOrFail($tracker);
        }

        return $this->sharedEntries($owner->id)->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($entry);
    }
}
