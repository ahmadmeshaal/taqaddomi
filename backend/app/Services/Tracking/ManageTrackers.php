<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Tracking\Category;
use App\Models\Tracking\Tag;
use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;
use App\Services\Account\AccountAccess;
use App\Services\Account\UserProfiles;
use App\Services\Admin\ModerationContentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageTrackers
{
    public function __construct(private HabitSchedules $schedules) {}

    public function visible(Tracker $tracker, ?User $viewer): bool
    {
        return ! $tracker->isArchived()
            && $tracker->visibility === 'shared'
            && app(UserProfiles::class)->publiclyVisible($tracker->user, $viewer)
            && ! app(ModerationContentAccess::class)->directlyRestricted($tracker);
    }

    public function save(User $actor, array $data, ?int $id = null): Tracker
    {
        return DB::transaction(function () use ($actor, $data, $id) {
            $owner = $this->lockOwner($actor);
            $tracker = $id === null
                ? new Tracker
                : $this->owned($owner, $id)->lockForUpdate()->firstOrFail();

            if ($id === null) {
                $timezone = app(UserProfiles::class)->settings($owner)->timezone;
                $tracker->forceFill([
                    'user_id' => $owner->id, 'type' => $data['type'] ?? 'journey', 'status' => 'active',
                    'visibility' => 'private', 'timezone' => $timezone,
                    'start_date' => $data['start_date'] ?? CarbonImmutable::today($timezone)->toDateString(),
                ]);
            }

            $schedule = $data['schedule'] ?? null;
            if ($tracker->isHabit()) {
                if (array_key_exists('target_date', $data)) {
                    throw ValidationException::withMessages(['target_date' => 'Only Journeys support a target date.']);
                }
                if ($id === null && $schedule === null) {
                    throw ValidationException::withMessages(['schedule' => 'Choose a Habit schedule.']);
                }
                if ($tracker->exists && $schedule !== null) {
                    abort_if(app(ModerationContentAccess::class)->directlyRestricted($tracker), 404);
                }
            } elseif ($schedule !== null) {
                throw ValidationException::withMessages(['schedule' => 'Only Habits support schedules.']);
            }

            if (($data['visibility'] ?? null) === 'public') {
                if (! app(UserProfiles::class)->publiclyVisible($owner) || $tracker->isArchived()
                    || ($tracker->exists && app(ModerationContentAccess::class)->directlyRestricted($tracker))) {
                    throw ValidationException::withMessages(['visibility' => 'This journey is not eligible for public sharing.']);
                }
                $data['visibility'] = 'shared';
            }

            $start = $tracker->start_date->toDateString();
            if ($id === null && $start > CarbonImmutable::today($tracker->timezone)->toDateString()) {
                throw ValidationException::withMessages(['start_date' => 'The start date cannot be in the future.']);
            }
            if (isset($data['target_date']) && $data['target_date'] < $start) {
                throw ValidationException::withMessages(['target_date' => 'The target date cannot precede Day 1.']);
            }
            if (isset($data['category_id']) && ! Category::active()->whereKey($data['category_id'])->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['category_id' => 'Select an active category.']);
            }
            $tagIds = $data['tag_ids'] ?? null;
            if ($tagIds !== null && Tag::active()->whereKey($tagIds)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($tagIds)) {
                throw ValidationException::withMessages(['tag_ids' => 'Select active tags.']);
            }
            if (($data['visibility'] ?? null) === 'private' && $tracker->exists && $tracker->visibility !== 'private') {
                $this->hideEntries($tracker);
            }
            unset($data['schedule']);
            $tracker->fill($data)->save();
            if ($schedule !== null) {
                if ($id === null) {
                    $this->schedules->begin($tracker, $schedule);
                } else {
                    $this->schedules->change($tracker, $schedule);
                }
            }
            if ($tagIds !== null) {
                $tracker->tags()->sync($tagIds);
            }
            if ($id === null) {
                $this->event($tracker, null, 'active');
            }

            $this->schedules->loadFor(collect([$tracker]));

            return $tracker->load('category', 'tags');
        });
    }

    public function transition(User $actor, int $id, string $action): Tracker
    {
        return DB::transaction(function () use ($actor, $id, $action) {
            $owner = $this->lockOwner($actor);
            $tracker = $this->owned($owner, $id)->lockForUpdate()->firstOrFail();
            $old = $tracker->isArchived() ? 'archived' : $tracker->status;
            $now = CarbonImmutable::now('UTC');
            $localDate = $now->setTimezone($tracker->timezone)->toDateString();

            $changes = match ($action) {
                'complete' => $old === 'active' && $localDate >= $tracker->start_date->toDateString()
                    ? ['status' => 'completed', 'completed_at' => $now, 'completed_on' => $localDate] : null,
                'reopen' => $old === 'completed'
                    ? ['status' => 'active', 'completed_at' => null, 'completed_on' => null] : null,
                'archive' => $old !== 'archived' ? ['archived_at' => $now, 'visibility' => 'private'] : null,
                'restore' => $old === 'archived' ? ['archived_at' => null, 'visibility' => 'private'] : null,
                default => null,
            };
            abort_if($changes === null, 409, 'This lifecycle transition is unavailable.');
            if ($action === 'archive' || $action === 'restore') {
                $this->hideEntries($tracker);
            }
            $tracker->forceFill($changes)->save();
            $this->event($tracker, $old, $tracker->isArchived() ? 'archived' : $tracker->status);

            $this->schedules->loadFor(collect([$tracker]));

            return $tracker->load('category', 'tags');
        });
    }

    public function owned(User $user, int $id)
    {
        return $user->trackers()->whereIn('type', ['journey', 'habit'])->whereKey($id);
    }

    private function lockOwner(User $actor): User
    {
        $owner = User::lockForUpdate()->findOrFail($actor->id);
        abort_unless(app(AccountAccess::class)->permits($owner, $actor->auth_version), 403);

        return $owner;
    }

    private function event(Tracker $tracker, ?string $old, string $new): void
    {
        $now = CarbonImmutable::now('UTC');
        TrackerStatusEvent::forceCreate([
            'tracker_id' => $tracker->id, 'old_status' => $old, 'new_status' => $new,
            'occurred_at' => $now, 'effective_date' => $now->setTimezone($tracker->timezone)->toDateString(),
        ]);
    }

    private function hideEntries(Tracker $tracker): void
    {
        $tracker->entries()->where('visibility', 'shared')->update(['visibility' => 'private']);
        DB::table('posts')->whereIn('entry_id', $tracker->entries()->select('id'))
            ->where('status', 'published')->update([
                'status' => 'unpublished', 'unpublished_at' => now(), 'updated_at' => now(),
            ]);
    }
}
