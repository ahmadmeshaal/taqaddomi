<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Resources\User\TrackerResource;
use App\Services\Account\UserProfiles;
use App\Services\Tracking\DashboardActivity;
use App\Services\Tracking\HabitProgress;
use App\Services\Tracking\HabitSchedules;
use App\Services\Tracking\JourneyProgress;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class PersonalDashboardController extends Controller
{
    public function show(Request $request, DashboardActivity $activity, JourneyProgress $journeys, HabitSchedules $schedules,
        HabitProgress $habits, UserProfiles $profiles)
    {
        $owner = $request->user('web');
        $now = $this->accountClock($request);
        $owned = $owner->trackers()->whereIn('type', ['journey', 'habit']);
        $counts = (clone $owned)->toBase()->selectRaw("
            COUNT(*) AS total,
            COUNT(CASE WHEN archived_at IS NULL AND status = 'active' THEN 1 END) AS active,
            COUNT(CASE WHEN archived_at IS NULL AND status = 'completed' THEN 1 END) AS completed,
            COUNT(archived_at) AS archived
        ")->first();
        $journeyRows = (clone $owned)->active()->journeys()->latest()->latest('id')->limit(4)->get();
        $habitRows = (clone $owned)->active()->where('type', 'habit')->latest()->latest('id')->limit(8)->get();
        $trackers = $journeyRows->concat($habitRows)->load(['category', 'tags']);
        $journeys->loadCardCounts($trackers, false);
        $schedules->loadFor($habitRows);
        $habits->addCardSummaries($habitRows);

        $canShare = $profiles->publiclyVisible($owner);
        foreach ($trackers as $tracker) {
            $tracker->setAttribute('entry_sharing_permitted', $canShare && $tracker->visibility === 'shared' && ! $tracker->entry_access_restricted);
        }

        $completed = ['day' => 0, 'week' => 0, 'month' => 0];
        $dueToday = 0;
        foreach ($habitRows as $habit) {
            $progress = $habit->habit_progress;
            $period = $progress['period'] ?? null;
            if (! $period || ($progress['state'] ?? null) !== 'active') {
                continue;
            }
            if ($period['status'] === 'completed') {
                $completed[$period['unit']]++;
            }
            if ($period['unit'] === 'day' && $period['required_attempts'] && $period['status'] !== 'skipped') {
                $dueToday++;
            }
        }

        $rows = TrackerResource::collection($trackers)->resolve($request);
        foreach ($rows as $index => &$row) {
            $tracker = $trackers[$index];
            $row['activity_restricted'] = (bool) $tracker->entry_access_restricted;
            $row['can_record_entry'] = ! $row['activity_restricted'] && $tracker->start_date->toDateString() <= $row['local_today'];
        }
        unset($row);

        $overview = [
            'user' => Arr::only($profiles->profile($owner), ['full_name', 'username', 'avatar_url']),
            'tracker_counts' => array_map('intval', (array) $counts),
            'focus' => ['day_requirements' => $dueToday, 'completed_periods' => $completed, 'trackers' => $rows],
            'local_hour' => $now->hour,
            'activity' => $activity->overview($owner, $now, includeWeek: true),
        ];

        if ($request->routeIs('pages.dashboard')) {
            $filters = app(\App\Http\Requests\User\PersonalAnalyticsRequest::class)->validated();
            $overview['analytics'] = app(\App\Services\Tracking\PersonalAnalytics::class)->report($owner, $filters);
            if ($request->hasAny(['month', 'date'])) {
                $activityFilters = $request->validate(['month' => 'sometimes|date_format:Y-m', 'date' => 'sometimes|date_format:Y-m-d']);
                $overview['activity'] = $activity->overview($owner, $now, $activityFilters['month'] ?? null, $activityFilters['date'] ?? null, includeWeek: true);
            }

            return view('user.dashboard', $overview);
        }

        return $this->respond($overview);
    }

    public function activity(Request $request, DashboardActivity $activity)
    {
        $filters = $request->validate([
            'month' => ['sometimes', 'required', 'date_format:Y-m'],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
        ]);

        return $this->respond($activity->overview($request->user('web'), $this->accountClock($request),
            $filters['month'] ?? null, $filters['date'] ?? null));
    }

    private function accountClock(Request $request): CarbonImmutable
    {
        $timezone = $request->user('web')->settings?->timezone ?? 'Asia/Amman';

        return CarbonImmutable::now($timezone);
    }

    private function respond(array $data)
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }
}
