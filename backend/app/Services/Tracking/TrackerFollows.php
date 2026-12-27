<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Tracking\Tracker;
use App\Policies\SocialRelationshipPolicy;
use App\Services\Account\SocialRelationshipLocks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class TrackerFollows
{
    public function __construct(private SocialRelationshipLocks $locks, private SocialRelationshipPolicy $policy) {}

    public function state(?User $actor, Tracker $tracker): ?bool
    {
        return $actor && $this->policy->followTracker($actor, $tracker)
            ? $this->edge($actor, $tracker)->exists() : null;
    }

    public function change(User $actor, int $trackerId, bool $follow): void
    {
        $ownerId = Tracker::findOrFail($trackerId)->user_id;
        $this->locks->withinPair($actor, $ownerId, function (User $actor, User $owner) use ($trackerId, $follow) {
            $tracker = Tracker::where('user_id', $owner->id)->lockForUpdate()->findOrFail($trackerId);
            $tracker->setRelation('user', $owner);
            if (! $follow) {
                $this->edge($actor, $tracker)->delete();

                return;
            }

            abort_unless($this->policy->followTracker($actor, $tracker), 404);
            DB::table('tracker_follows')->insertOrIgnore([
                'user_id' => $actor->id, 'tracker_id' => $tracker->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    private function edge(User $actor, Tracker $tracker): Builder
    {
        return DB::table('tracker_follows')->where(['user_id' => $actor->id, 'tracker_id' => $tracker->id]);
    }
}
