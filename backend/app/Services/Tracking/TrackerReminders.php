<?php

namespace App\Services\Tracking;

use App\Models\Account\User;
use App\Models\Tracking\Reminder;
use App\Models\Tracking\Tracker;
use App\Services\Account\AccountAccess;
use App\Services\Account\UserNotifications;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TrackerReminders
{
    public function __construct(
        private AccountAccess $accounts,
        private JourneyEntryAccess $restrictions,
        private UserNotifications $notifications,
    ) {}

    public function forTracker(User $owner, int $tracker): Builder
    {
        $this->ownedTracker($owner, $tracker)->firstOrFail();

        return Reminder::where(['user_id' => $owner->id, 'tracker_id' => $tracker]);
    }

    public function save(User $actor, int $trackerId, ?int $id, array $input): Reminder
    {
        return DB::transaction(function () use ($actor, $trackerId, $id, $input) {
            $owner = User::lockForUpdate()->findOrFail($actor->id);
            abort_unless($this->accounts->permits($owner, $actor->auth_version), 403);
            $tracker = $this->ownedTracker($owner, $trackerId)->active()->lockForUpdate()->firstOrFail();
            $reminders = $owner->reminders()->where('tracker_id', $trackerId);
            $reminder = $id === null ? null : (clone $reminders)->lockForUpdate()->findOrFail($id);

            $schedule = ['type' => $input['type']];
            if ($input['type'] === 'weekdays') {
                $days = array_map('intval', $input['weekdays']);
                sort($days);
                $schedule['weekdays'] = $days;
            }
            $time = $input['local_time'].':00';
            $matching = (clone $reminders)->where('local_time', $time)->get()
                ->first(fn (Reminder $existing) => $existing->schedule === $schedule && $existing->timezone === $tracker->timezone);
            if ($reminder && $matching && $reminder->id !== $matching->id) {
                throw ValidationException::withMessages(['local_time' => __('A reminder already exists for this schedule.')]);
            }

            $reminder ??= $matching ?? $owner->reminders()->make();
            $reminder->forceFill(['tracker_id' => $trackerId, 'local_time' => $time, 'timezone' => $tracker->timezone,
                'schedule' => $schedule, 'is_active' => true]);
            if ($reminder->isDirty() || $reminder->next_run_at === null) {
                $next = $this->nextOccurrence($reminder, CarbonImmutable::now('UTC'));
                abort_unless($next, 422);
                $reminder->next_run_at = $next;
                $reminder->save();
            }

            return $reminder;
        }, 5);
    }

    public function remove(User $actor, int $trackerId, int $id): void
    {
        DB::transaction(function () use ($actor, $trackerId, $id) {
            $owner = User::lockForUpdate()->findOrFail($actor->id);
            abort_unless($this->accounts->permits($owner, $actor->auth_version), 403);
            $this->ownedTracker($owner, $trackerId)->lockForUpdate()->firstOrFail();
            $owner->reminders()->where('tracker_id', $trackerId)->findOrFail($id)->delete();
        }, 5);
    }

    public function dispatchDue(): int
    {
        $now = CarbonImmutable::now('UTC');
        $due = Reminder::due($now)->whereIn('schedule->type', ['daily', 'weekdays', 'weekly'])
            ->orderBy('next_run_at')->orderBy('id')->limit(500)->get(['id', 'user_id', 'tracker_id']);
        $sent = 0;

        foreach ($due as $candidate) {
            $sent += (int) DB::transaction(function () use ($candidate, $now) {
                $owner = User::lockForUpdate()->find($candidate->user_id);
                $tracker = $owner ? $this->ownedTracker($owner, $candidate->tracker_id)->active()->lockForUpdate()->first() : null;
                $reminder = Reminder::due($now)->where(['user_id' => $candidate->user_id, 'tracker_id' => $candidate->tracker_id])
                    ->lockForUpdate()->find($candidate->id);
                if (! $reminder) {
                    return false;
                }

                $next = $tracker ? $this->nextOccurrence($reminder, $now) : null;
                $sent = $next && $this->notifications->reminder($owner, $reminder);
                $reminder->forceFill(['next_run_at' => $next, 'is_active' => $next !== null]);
                if ($sent) {
                    $reminder->last_sent_at = $now;
                }
                $reminder->save();

                return $sent;
            }, 5);
        }

        return $sent;
    }

    private function ownedTracker(User $owner, int $id): Builder
    {
        return Tracker::whereKey($id)->where('user_id', $owner->id)->whereIn('type', ['journey', 'habit'])
            ->whereNotIn('trackers.id', $this->restrictions->restrictedTargets('tracker'));
    }

    private function nextOccurrence(Reminder $reminder, CarbonImmutable $after): ?CarbonImmutable
    {
        $type = $reminder->schedule['type'] ?? null;
        $days = $reminder->schedule['weekdays'] ?? [];
        if (! in_array($type, ['daily', 'weekdays', 'weekly'], true) || ! is_array($days)
            || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $reminder->local_time)) {
            return null;
        }

        try {
            $local = $after->setTimezone(new DateTimeZone($reminder->timezone));
        } catch (\Exception) {
            return null;
        }

        for ($offset = 0; $offset <= 7; $offset++) {
            $day = $local->startOfDay()->addDays($offset);
            if ($type !== 'daily' && ! in_array($day->dayOfWeek, $days, true)) {
                continue;
            }
            $occurrence = $day->setTimeFromTimeString($reminder->local_time);
            if ($occurrence->gt($after)) {
                return $occurrence->utc();
            }
        }

        return null;
    }
}
