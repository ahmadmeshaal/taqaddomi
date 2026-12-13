<?php

namespace App\Services\Tracking;

use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Tracker;
use App\Services\Account\AccountAccess;
use App\Services\Admin\ModerationContentAccess;
use Carbon\CarbonImmutable;

class HabitInterruptions
{
    public function for(Tracker $tracker, CarbonImmutable $now): array
    {
        $windows = [];
        $start = null;
        foreach ($tracker->statusEvents()->where('occurred_at', '<=', $now)->orderBy('occurred_at')->orderBy('id')->get() as $event) {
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

        $restrictions = ModerationAction::query()->whereIn('status', ['active', 'revoked', 'expired'])
            ->where(fn ($query) => $query->where(fn ($action) => $action
                ->where('target_type', 'tracker')->where('target_id', $tracker->id)
                ->where('action_type', ModerationContentAccess::RESTRICTION))
                ->orWhere(fn ($action) => $action->where('target_type', 'user')->where('target_id', $tracker->user_id)
                    ->whereIn('action_type', [AccountAccess::SUSPENSION, AccountAccess::BAN])))->get();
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
