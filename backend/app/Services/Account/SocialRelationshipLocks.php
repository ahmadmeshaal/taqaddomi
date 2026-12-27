<?php

namespace App\Services\Account;

use App\Models\Account\User;
use Closure;
use Illuminate\Support\Facades\DB;

class SocialRelationshipLocks
{
    public function __construct(private AccountAccess $access) {}

    public function withinPair(User $actor, int $otherId, Closure $operation): mixed
    {
        abort_if($actor->id === $otherId, 422);

        return DB::transaction(function () use ($actor, $otherId, $operation) {
            // Serialize both directions in the same order, before reading any edge.
            $users = User::whereKey([$actor->id, $otherId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lockedActor = $users->get($actor->id);
            $other = $users->get($otherId);

            abort_unless($lockedActor && $this->access->permits($lockedActor, $actor->auth_version), 403);
            abort_unless($other, 404);

            return $operation($lockedActor, $other);
        }, 5);
    }
}
