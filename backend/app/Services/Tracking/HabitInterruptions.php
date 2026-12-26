<?php

namespace App\Services\Tracking;

use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;
use App\Services\Account\AccountAccess;
use App\Services\Admin\ModerationContentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class HabitInterruptions
{
    public function for(Tracker $tracker, CarbonImmutable $now): array
    {
        return $this->forTrackers(collect([$tracker]), $now)[$tracker->id];
    }

    public function forTrackers(Collection $trackers, CarbonImmutable $now, ?CarbonImmutable $from = null): array
    {
        $events = TrackerStatusEvent::query()->whereIn('tracker_id', $trackers->pluck('id'))
            ->where('occurred_at', '<=', $now)
            ->when($from, fn ($query) => $query->where(fn ($window) => $window->where('occurred_at', '>=', $from)
                ->orWhere('id', TrackerStatusEvent::query()->from('tracker_status_events as preceding')
                    ->select('preceding.id')->whereColumn('preceding.tracker_id', 'tracker_status_events.tracker_id')
                    ->where('preceding.occurred_at', '<', $from)->latest('preceding.occurred_at')->latest('preceding.id')->limit(1))))
            ->orderBy('occurred_at')->orderBy('id')->get()->groupBy('tracker_id');
        $restrictions = ModerationAction::query()->whereIn('status', ['active', 'revoked', 'expired'])
            ->where(fn ($query) => $query->where(fn ($action) => $action
                ->where('target_type', 'tracker')->whereIn('target_id', $trackers->pluck('id'))
                ->where('action_type', ModerationContentAccess::RESTRICTION))
                ->orWhere(fn ($action) => $action->where('target_type', 'user')->whereIn('target_id', $trackers->pluck('user_id')->unique())
                    ->whereIn('action_type', [AccountAccess::SUSPENSION, AccountAccess::BAN])))
            ->where(fn ($query) => $query->where('starts_at', '<=', $now)
                ->orWhere(fn ($legacy) => $legacy->whereNull('starts_at')->where('created_at', '<=', $now)))
            ->when($from, fn ($query) => $query
                ->where(fn ($ends) => $ends->whereNull('ends_at')->orWhere('ends_at', '>', $from))
                ->where(fn ($ends) => $ends->whereNull('revoked_at')->orWhere('revoked_at', '>', $from)))
            ->get()->groupBy(['target_type', 'target_id']);

        return $trackers->mapWithKeys(fn (Tracker $tracker) => [$tracker->id => $this->windows(
            $tracker, $now, $events[$tracker->id] ?? [],
            [...($restrictions['tracker'][$tracker->id] ?? []), ...($restrictions['user'][$tracker->user_id] ?? [])],
        )])->all();
    }

    private function windows(Tracker $tracker, CarbonImmutable $now, iterable $events, iterable $restrictions): array
    {
        $windows = [];
        $start = null;
        foreach ($events as $event) {
            $time = $event->occurred_at->toImmutable();
            if (in_array($event->new_status, ['completed', 'archived'], true)) {
                $start ??= $time;
            } elseif ($event->new_status === 'active' && $start) {
                $windows[] = [$start, $time->eq($start) ? $time->addMicrosecond() : $time];
                $start = null;
            }
        }
        if (! $tracker->canAcceptEntries() && ! $start) {
            $start = ($tracker->completed_at ?? $tracker->archived_at)?->toImmutable();
        }
        if ($start) {
            $windows[] = [$start, null];
        }

        foreach ($restrictions as $restriction) {
            $from = ($restriction->starts_at ?? $restriction->created_at)->toImmutable();
            $end = $restriction->ends_at?->toImmutable();
            if ($restriction->revoked_at && ($end === null || $restriction->revoked_at->lt($end))) {
                $end = $restriction->revoked_at->toImmutable();
            }
            if ($from->lte($now) && ($end === null || $end->gt($from))) {
                $windows[] = [$from, $end];
            }
        }

        usort($windows, fn (array $first, array $second) => $first[0] <=> $second[0]);
        $combined = [];
        foreach ($windows as [$from, $to]) {
            if ($to !== null && ! $to->gt($from)) {
                continue;
            }
            $last = array_key_last($combined);
            if ($last === null || ($combined[$last][1] !== null && $combined[$last][1]->lt($from))) {
                $combined[] = [$from, $to];
            } elseif ($combined[$last][1] !== null && ($to === null || $to->gt($combined[$last][1]))) {
                $combined[$last][1] = $to;
            }
        }

        return $combined;
    }

    public function overlapping(array $windows, CarbonImmutable $start, CarbonImmutable $end): ?array
    {
        foreach ($windows as [$from, $to]) {
            if ($from->gte($end)) {
                break;
            }
            if ($to === null || $to->gt($start)) {
                return [$from, $to];
            }
        }

        return null;
    }
}
