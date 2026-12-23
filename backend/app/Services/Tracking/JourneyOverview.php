<?php

namespace App\Services\Tracking;

use App\Http\Resources\User\JourneyResource;
use App\Models\Account\User;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Account\UserProfiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class JourneyOverview
{
    public function __construct(private JourneyEntryAccess $access) {}

    private function trackers(User $owner, bool $public = false): Builder
    {
        return Tracker::journeys()->where('user_id', $owner->id)->whereNotIn('id', $this->access->restrictedTrackers())
            ->when($public, fn ($q) => $q->whereNull('archived_at')->where('visibility', 'shared'));
    }

    private function entries(Builder $trackers, bool $public = false): Builder
    {
        return $this->access->filterEntries(Entry::query(), ! $public)
            ->whereIn('tracker_id', (clone $trackers)->select('id'));
    }

    public function profile(User $owner, bool $public): array
    {
        $trackers = $this->trackers($owner, $public);
        $summary = $this->entries($trackers, $public)->toBase()
            ->selectRaw('COUNT(*) AS total, MAX(DATE(activity_date)) AS latest')->first();

        return ['journeys' => (clone $trackers)->count(), 'active' => $trackers->active()->count(),
            'entries' => (int) $summary->total, 'last_activity' => $summary->latest];
    }

    private function today(User $owner): CarbonImmutable
    {
        return CarbonImmutable::now(app(UserProfiles::class)->settings($owner)->timezone);
    }

    public function week(User $owner): array
    {
        $now = $this->today($owner);
        $first = $now->startOfWeek(CarbonImmutable::SUNDAY);
        $query = $this->entries($this->trackers($owner))->toBase()
            ->whereBetween('created_at', [$first->utc(), $now->utc()]);
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $first->addDays($i);
            $query->selectRaw("COUNT(CASE WHEN created_at >= ? AND created_at < ? THEN 1 END) AS d$i",
                [$day->utc(), $day->addDay()->utc()]);
            $days[] = ['date' => $day->toDateString()];
        }
        $counts = $query->first();
        foreach (array_keys($days) as $i) {
            $days[$i]['count'] = (int) $counts->{'d'.$i};
        }

        return ['today' => $now->toDateString(), 'hour' => $now->hour, 'timezone' => $now->timezoneName,
            'next_midnight' => $now->startOfDay()->addDay()->toIso8601String(), 'days' => $days];
    }

    public function focus(User $owner): array
    {
        $now = $this->today($owner);
        $trackers = $this->trackers($owner)->active()->with(['category', 'tags'])->latest('id')->limit(4)->get();
        $this->access->loadCardActivity($trackers, $owner);
        $counts = $this->access->filterEntries(Entry::query(), true)->whereIn('tracker_id', $trackers->modelKeys())
            ->whereBetween('created_at', [$now->startOfDay()->utc(), $now->utc()])
            ->selectRaw('tracker_id, COUNT(*) AS total')->groupBy('tracker_id')->pluck('total', 'tracker_id');

        return ['has_journeys' => $trackers->isNotEmpty() || $this->trackers($owner)->exists(), 'rows' => $trackers->map(fn ($tracker) => [
            'journey' => new JourneyResource($tracker), 'logged_today' => (int) ($counts[$tracker->id] ?? 0),
        ]), 'next_midnight' => $now->startOfDay()->addDay()->toIso8601String()];
    }
}
