<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\JourneyEntryRequest;
use App\Http\Requests\User\TrackerRequest;
use App\Http\Resources\User\JourneyEntryResource;
use App\Http\Resources\User\TrackerResource;
use App\Models\Tracking\Category;
use App\Models\Tracking\Tag;
use App\Services\Account\UserProfiles;
use App\Services\Social\PostSources;
use App\Services\Tracking\HabitCalendar;
use App\Services\Tracking\HabitProgress;
use App\Services\Tracking\HabitSchedules;
use App\Services\Tracking\JourneyEntries;
use App\Services\Tracking\JourneyEntryAccess;
use App\Services\Tracking\JourneyProgress;
use App\Services\Tracking\ManageTrackers;
use App\Services\Tracking\TrackerFollows;
use Illuminate\Http\Request;

class TrackerPageController extends Controller
{
    public function show(Request $request, int $id, JourneyEntryAccess $access, JourneyProgress $progress, HabitCalendar $habits, HabitSchedules $schedules, HabitProgress $habitProgress, UserProfiles $profiles)
    {
        $public = $request->routeIs('pages.public-tracker');
        if ($public) {
            $request->query->set('audience', 'public');
        }
        $filters = $request->validate(['month' => 'sometimes|date_format:Y-m', 'date' => 'sometimes|date_format:Y-m-d']);
        $viewer = $request->user('web');
        $tracker = $access->tracker($id, $viewer, $public);
        $tracker->loadMissing('category', 'tags');
        $schedules->loadFor(collect([$tracker]));
        $calendar = $tracker->isHabit() ? $habits->calendar($tracker, $viewer, $public, $filters['month'] ?? null)
            : $progress->calendar($tracker, $viewer, $public, $filters['month'] ?? null);
        $entries = $progress->inPeriod($access->visibleTo($tracker, $viewer, $public), $tracker)
            ->when(isset($filters['date']), fn ($query) => $query->whereDate('activity_date', $filters['date']))
            ->with('attachments.mediaAsset')->latest('activity_date')->latest('id')->paginate(10)->withQueryString();
        $shareableEntries = ! $public && $viewer?->id === $tracker->user_id && $profiles->publiclyVisible($viewer)
            ? app(PostSources::class)->sharedEntries($viewer->id)->whereKey($entries->getCollection()->modelKeys())
                ->whereDoesntHave('post', fn ($posts) => $posts->removed())->pluck('id')->all() : [];
        $entries->through(function ($entry) use ($tracker, $request) {
            return (new JourneyEntryResource($entry->setRelation('tracker', $tracker)))->resolve($request);
        });

        $resolved = (new TrackerResource($tracker))->resolve($request);
        $habitSummary = (! $public && $resolved['owner'] && $tracker->isHabit()) ? $habitProgress->summary($tracker) : null;

        return view('user.trackers.show', [
            'tracker' => $resolved,
            'entries' => $entries,
            'calendar' => $calendar,
            'habitProgress' => $habitSummary,
            'categories' => $resolved['owner'] ? Category::active()->orderBy('id')->get(['id', 'name_en', 'name_ar']) : collect(),
            'tags' => $resolved['owner'] ? Tag::where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'canShare' => $resolved['owner'] && $profiles->publiclyVisible($viewer),
            'trackerFollowed' => app(TrackerFollows::class)->state($viewer, $tracker),
            'shareableEntries' => $shareableEntries,
        ]);
    }

    public function checkIn(Request $request, int $id, JourneyEntries $entries)
    {
        $data = $request->validate(['activity_date' => 'sometimes|required|date_format:Y-m-d', 'request_key' => 'required|uuid']);
        $entries->save($request->user('web'), $id, ['activity_date' => $data['activity_date'] ?? now()->toDateString()],
            requestKey: $data['request_key'], quickCheckIn: true);

        return to_route('pages.tracker', $id);
    }

    public function save(TrackerRequest $request, ManageTrackers $trackers, ?int $id = null)
    {
        $tracker = $trackers->save($request->user('web'), $request->validated(), $id);

        return to_route('pages.tracker', $tracker->id);
    }

    public function transition(Request $request, int $id, string $action, ManageTrackers $trackers)
    {
        $trackers->transition($request->user('web'), $id, $action);

        return to_route('pages.tracker', $id);
    }

    public function saveEntry(JourneyEntryRequest $request, int $id, JourneyEntries $entries, ?int $entry = null)
    {
        $key = $request->validate(['request_key' => ['nullable', 'uuid']]);
        $entries->save($request->user('web'), $id, $request->validated(), $entry, requestKey: $key['request_key'] ?? null);

        return to_route('pages.tracker', $id);
    }

    public function removeEntry(Request $request, int $id, int $entry, JourneyEntries $entries)
    {
        $entries->remove($request->user('web'), $id, $entry);

        return to_route('pages.tracker', $id);
    }
}
