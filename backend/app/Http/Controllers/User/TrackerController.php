<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\TrackerRequest;
use App\Http\Resources\User\TrackerResource;
use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Tag;
use App\Models\Tracking\Tracker;
use App\Services\Account\UserProfiles;
use App\Services\Tracking\HabitProgress;
use App\Services\Tracking\HabitSchedules;
use App\Services\Tracking\JourneyProgress;
use App\Services\Tracking\ManageTrackers;
use Illuminate\Http\Request;

class TrackerController extends Controller
{
    public function index(Request $request, JourneyProgress $progress, UserProfiles $profiles, HabitSchedules $schedules, HabitProgress $habits)
    {
        $filters = $request->validate([
            'type' => ['in:all,journey,habit'],
            'q' => ['nullable', 'string', 'max:150'], 'status' => ['in:all,active,completed,archived'],
            'visibility' => ['in:private,public,members_only'], 'sort' => ['in:recent,oldest,title'],
            'category_id' => ['integer', 'min:1'], 'tag_id' => ['integer', 'min:1'],
            'page' => ['integer', 'min:1'], 'per_page' => ['integer', 'between:1,30'],
            'include_habit_progress' => ['sometimes', 'boolean'],
        ]);
        $owner = $request->user('web');
        $type = $filters['type'] ?? ($request->routeIs('pages.*') ? 'all' : 'journey');
        $owned = $owner->trackers()->whereIn('type', $type === 'all' ? ['journey', 'habit'] : [$type]);
        $query = (clone $owned)->with('category', 'tags');
        $status = $request->routeIs('pages.add-entry') ? 'active' : ($filters['status'] ?? 'all');
        if ($status === 'archived') {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }
        if (isset($filters['q'])) {
            $term = strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']);
            $query->whereRaw("title LIKE ? ESCAPE '!'", ['%'.$term.'%']);
        }
        if (isset($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }
        if (isset($filters['tag_id'])) {
            $query->whereHas('tags', fn ($tags) => $tags->where('tags.id', $filters['tag_id']));
        }
        if (isset($filters['visibility'])) {
            $query->where('visibility', $filters['visibility'] === 'public' ? 'shared' : $filters['visibility']);
        }
        match ($filters['sort'] ?? 'recent') {
            'title' => $query->orderBy('title'),
            'oldest' => $query->orderBy('created_at'),
            default => $query->latest('created_at'),
        };

        $page = $query->orderBy('id')->paginate($filters['per_page'] ?? 12)->withQueryString();
        $progress->addCardCounts($page, false);
        $schedules->loadFor($page->getCollection());
        if ($filters['include_habit_progress'] ?? true) {
            $habits->addCardSummaries($page->getCollection());
        }
        $ownerCanShare = $profiles->publiclyVisible($owner);
        foreach ($page as $tracker) {
            $tracker->setAttribute('entry_sharing_permitted', $ownerCanShare && $tracker->visibility === 'shared'
                && ! $tracker->isArchived() && ! $tracker->entry_access_restricted);
        }

        if ($request->routeIs('pages.trackers', 'pages.add-entry')) {
            $page->through(fn ($tracker) => (new TrackerResource($tracker))->resolve($request));

            return view('user.trackers.index', [
                'trackers' => $page,
                'addEntry' => $request->routeIs('pages.add-entry'),
                'categories' => \App\Models\Tracking\Category::active()->orderBy('id')->get(['id', 'name_en', 'name_ar']),
                'tags' => Tag::where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'canShare' => $ownerCanShare,
                'counts' => [
                    'all' => (clone $owned)->whereNull('archived_at')->count(),
                    'active' => (clone $owned)->active()->count(),
                    'completed' => (clone $owned)->whereNull('archived_at')->completed()->count(),
                    'archived' => (clone $owned)->archived()->count(),
                ],
            ]);
        }

        return TrackerResource::collection($page)
            ->additional(['counts' => [
                'all' => (clone $owned)->whereNull('archived_at')->count(),
                'active' => (clone $owned)->active()->count(),
                'completed' => (clone $owned)->whereNull('archived_at')->completed()->count(),
                'archived' => (clone $owned)->archived()->count(),
            ]]);
    }

    public function tags()
    {
        return response()->json(['data' => Tag::active()->orderBy('name')->get(['id', 'name'])]);
    }

    public function create(TrackerRequest $request, ManageTrackers $trackers)
    {
        return (new TrackerResource($trackers->save($request->user('web'), $request->validated())))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id, ManageTrackers $trackers, HabitSchedules $schedules)
    {
        $tracker = Tracker::whereIn('type', ['journey', 'habit'])->with('category', 'tags', 'user')->findOrFail($id);
        $ownerView = $request->query('audience') !== 'public' && $request->user('web')?->id === $tracker->user_id;
        abort_unless($ownerView || $trackers->visible($tracker, $request->user('web')), 404);

        $schedules->loadFor(collect([$tracker]));

        return (new TrackerResource($tracker))->response()->header('Cache-Control', 'private, no-store');
    }

    public function update(TrackerRequest $request, int $id, ManageTrackers $trackers)
    {
        return new TrackerResource($trackers->save($request->user('web'), $request->validated(), $id));
    }

    public function transition(Request $request, int $id, string $action, ManageTrackers $trackers)
    {
        return new TrackerResource($trackers->transition($request->user('web'), $id, $action));
    }

    public function profile(Request $request, string $username, UserProfiles $profiles, JourneyProgress $progress, HabitSchedules $schedules)
    {
        $owner = User::where('username', $username)->firstOrFail();
        abort_unless($profiles->publiclyVisible($owner, $request->user('web')), 404);
        $restricted = ModerationAction::query()->select('target_id')->where('target_type', 'tracker')
            ->where('action_type', 'restrict_distribution')->whereNull('revoked_at')->effectiveAt(now());

        $type = $request->validate(['type' => ['in:all,journey,habit']])['type'] ?? 'journey';
        $page = $owner->trackers()->whereIn('type', $type === 'all' ? ['journey', 'habit'] : [$type])->where('visibility', 'shared')
            ->whereNull('archived_at')->whereNotIn('id', $restricted)->with('category', 'tags')->latest('id')->paginate(12);
        $progress->addCardCounts($page, true);
        $schedules->loadFor($page->getCollection());

        return TrackerResource::collection($page)
            ->response()->header('Cache-Control', 'private, no-store');
    }
}
