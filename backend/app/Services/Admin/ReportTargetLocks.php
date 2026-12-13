<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Illuminate\Support\Facades\DB;

class ReportTargetLocks
{
    /** Domain locks precede the report lock, matching existing moderation writers. */
    public function lock(string $type, int $id): mixed
    {
        if (in_array($type, ['post', 'comment'], true)) {
            return app(SocialContentLocks::class)->lock($type, $id)[0];
        }
        if ($type === 'user') {
            return User::query()->lockForUpdate()->findOrFail($id);
        }
        if (in_array($type, ['entry', 'tracker'], true)) {
            $entry = $type === 'entry' ? Entry::withTrashed()->findOrFail($id) : null;
            $trackerId = $entry?->tracker_id ?? $id;
            $owner = Tracker::whereKey($trackerId)->value('user_id');
            User::query()->lockForUpdate()->findOrFail($owner);
            $tracker = Tracker::query()->lockForUpdate()->findOrFail($trackerId);
            abort_unless($tracker->user_id === $owner, 409);
            if (! $entry) {
                return $tracker;
            }
            $locked = Entry::withTrashed()->lockForUpdate()->findOrFail($id);
            abort_unless($locked->tracker_id === $tracker->id, 409);

            return $locked;
        }
        $table = match ($type) {
            'message' => 'messages', 'creator_profile' => 'creator_profiles', 'product' => 'products',
            'product_version' => 'product_versions', default => abort(404),
        };
        $target = DB::table($table)->where('id', $id)->lockForUpdate()->first(['id']);
        abort_unless($target, 404);

        return $target;
    }
}
