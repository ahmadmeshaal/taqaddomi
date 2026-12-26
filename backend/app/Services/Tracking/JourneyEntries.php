<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Media\EntryMedia;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Account\AccountAccess;
use App\Services\Admin\ModerationContentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class JourneyEntries
{
    public function __construct(private JourneyEntryAccess $access, private JourneyEntryMedia $media) {}

    public function save(User $actor, int $trackerId, array $data, ?int $entryId = null, ?string $requestKey = null, bool $quickCheckIn = false): Entry
    {
        // Reject inaccessible objects before decoding uploaded files.
        $tracker = $this->access->tracker($trackerId, $actor);
        abort_unless($tracker->user_id === $actor->id, 404);
        $this->requireActive($tracker);
        if ($entryId !== null) {
            $this->access->visibleTo($tracker, $actor)->findOrFail($entryId);
        }
        $uploads = [];
        foreach ($data['files'] ?? [] as $index => $file) {
            $uploads[] = $this->media->prepare($file, $index);
        }

        $written = [];
        try {
            [$entry, $replacedAssets] = DB::transaction(function () use ($actor, $trackerId, $data, $entryId, $uploads, $requestKey, $quickCheckIn, &$written) {
                $tracker = $this->lockTracker($actor, $trackerId);
                $entry = $entryId === null ? new Entry : $this->access->visibleTo($tracker, $actor)->lockForUpdate()->findOrFail($entryId);
                abort_if($quickCheckIn && ! $tracker->isHabit(), 404);
                if ($tracker->isHabit() && $entryId === null) {
                    [$key, $fingerprint] = $this->habitRequest($requestKey, $data, $uploads, $quickCheckIn);
                    $previous = $tracker->entries()->withTrashed()->where('habit_request_key', $key)->first();
                    if ($previous) {
                        abort_if($previous->trashed() || ! hash_equals((string) $previous->habit_request_fingerprint, $fingerprint),
                            409, 'This check-in request has already been used.');
                        $existing = $this->access->visibleTo($tracker, $actor)->with('attachments.mediaAsset')->findOrFail($previous->id);

                        return [$existing->setRelation('tracker', $tracker), collect()];
                    }
                    $entry->forceFill(['habit_request_key' => $key, 'habit_request_fingerprint' => $fingerprint]);
                }
                $today = $tracker->localToday()->toDateString();
                $date = $data['activity_date'] ?? $entry->activity_date?->toDateString() ?? $today;
                if ($date < $tracker->start_date->toDateString() || $date > $today) {
                    throw ValidationException::withMessages(['activity_date' => 'Select a date between Day 1 and today in the tracker timezone.']);
                }

                $attendance = $quickCheckIn || $entry->is_habit_check_in;
                $visibility = $data['visibility'] ?? ($entry->visibility === 'shared' ? 'public' : 'private');
                if ($attendance && $visibility === 'public') {
                    throw ValidationException::withMessages(['visibility' => 'Quick Habit check-ins are private.']);
                }
                if ($visibility === 'public' && ! app(ManageTrackers::class)->visible($tracker, $actor)) {
                    throw ValidationException::withMessages(['visibility' => 'This tracker is not eligible for public sharing.']);
                }

                $existing = $entry->exists ? $entry->attachments()->get() : collect();
                $remove = array_map('intval', $data['remove_attachments'] ?? []);
                $removed = $existing->filter(fn (EntryMedia $attachment) => in_array($attachment->id, $remove, true)
                    || (array_key_exists('link', $data) && $attachment->external_url !== null));
                abort_unless(array_diff($remove, $existing->pluck('id')->all()) === [], 404);
                $retained = $existing->diff($removed);
                $entry->fill(Arr::only($data, ['title', 'content', 'duration_minutes']));
                if (! $attendance && ! filled($entry->content) && $retained->isEmpty() && ! $uploads && ! filled($data['link'] ?? null)) {
                    throw ValidationException::withMessages(['content' => 'Add text, a photo, a video or a link.']);
                }
                if ($retained->whereNotNull('media_asset_id')->count() + count($uploads) > 4) {
                    throw ValidationException::withMessages(['files' => 'An entry can contain up to four uploaded files.']);
                }
                $eligible = $entry->exists
                    ? $entry->streak_eligible && $date === $entry->activity_date->toDateString()
                    : $date === $today && (! $tracker->isHabit() || $this->habitEligible($tracker, $date));
                $entry->forceFill(['tracker_id' => $tracker->id, 'activity_date' => $date, 'is_habit_check_in' => $attendance,
                    'activity_timezone' => $tracker->timezone, 'original_local_date' => $entry->original_local_date ?? $today,
                    'streak_eligible' => $eligible, 'visibility' => $visibility === 'public' ? 'shared' : 'private']);
                // For attachment-only changes this still records when the entry was last modified.
                $entry->updated_at = now();
                $entry->save();

                foreach ($removed as $attachment) {
                    $attachment->delete();
                }
                $position = (int) $retained->max('sort_order') + 1;
                foreach ($uploads as $upload) {
                    $this->media->attach($entry, $actor->id, $upload, $written, $position++);
                }
                if (filled($data['link'] ?? null)) {
                    $entry->attachments()->save((new EntryMedia)->forceFill(['external_url' => $data['link'], 'sort_order' => $position]));
                }
                if ($visibility === 'private') {
                    $this->unpublish($entry);
                }

                return [$entry->setRelation('tracker', $tracker)->load('attachments.mediaAsset'), $removed->pluck('media_asset_id')->filter()->unique()];
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($written);
            throw $error;
        }

        foreach ($replacedAssets as $id) {
            try {
                $this->media->removeOrphan($id, $actor->id);
            } catch (Throwable $error) {
                report($error);
            }
        }

        return $entry;
    }

    public function remove(User $actor, int $trackerId, int $entryId): void
    {
        DB::transaction(function () use ($actor, $trackerId, $entryId) {
            $tracker = $this->lockTracker($actor, $trackerId);
            $entry = $this->access->visibleTo($tracker, $actor)->lockForUpdate()->findOrFail($entryId);
            $this->unpublish($entry);
            $entry->delete();
        });
    }

    private function lockTracker(User $actor, int $id): Tracker
    {
        $owner = User::lockForUpdate()->findOrFail($actor->id);
        abort_unless(app(AccountAccess::class)->permits($owner, $actor->auth_version), 404);
        $tracker = app(ManageTrackers::class)->owned($owner, $id)->lockForUpdate()->firstOrFail();
        abort_if(app(ModerationContentAccess::class)->directlyRestricted($tracker), 404);
        $tracker->setRelation('user', $owner);
        $this->requireActive($tracker);

        return $tracker;
    }

    private function requireActive(Tracker $tracker): void
    {
        abort_if($tracker->isArchived() || $tracker->status !== 'active', 409, 'Entries can only be changed on an active tracker.');
    }

    private function habitEligible(Tracker $tracker, string $date): bool
    {
        $schedule = $tracker->habitRules()->effectiveOn($date)->first();
        $day = CarbonImmutable::parse($date, $tracker->timezone);
        if (! $schedule || ! app(HabitPeriods::class)->scheduled($schedule, $day)) {
            return false;
        }
        [, , $start, $end] = app(HabitStreaks::class)->window($schedule, $day);
        $interruptions = app(HabitInterruptions::class);

        return $interruptions->overlapping($interruptions->for($tracker, CarbonImmutable::now('UTC')), $start, $end) === null;
    }

    private function habitRequest(?string $key, array $data, array $uploads, bool $quickCheckIn): array
    {
        if (! is_string($key) || ! preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $key)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Supply a unique Idempotency-Key for each Habit activity.']);
        }
        $fields = Arr::except($data, ['files']);
        ksort($fields);
        $files = array_map(fn (array $upload) => [$upload['type'], $upload['checksum']], $uploads);

        return [hash('sha256', $key), hash('sha256', json_encode([$fields, $files, $quickCheckIn], JSON_THROW_ON_ERROR))];
    }

    private function unpublish(Entry $entry): void
    {
        $entry->post()->where('status', 'published')
            ->update(['status' => 'unpublished', 'unpublished_at' => now(), 'updated_at' => now()]);
    }
}
