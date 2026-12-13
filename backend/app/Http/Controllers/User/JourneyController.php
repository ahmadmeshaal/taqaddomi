<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\JourneyRequest;
use App\Http\Resources\User\JourneyResource;
use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Tag;
use App\Models\Tracking\Tracker;
use App\Services\Account\UserProfiles;
use App\Services\Tracking\JourneyProgress;
use App\Services\Tracking\JourneyTrackers;
use Illuminate\Http\Request;

class JourneyController extends Controller
{
    public function index(Request $request, JourneyProgress $progress, UserProfiles $profiles)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'], 'status' => ['in:all,active,completed,archived'],
            'visibility' => ['in:private,public,members_only'], 'sort' => ['in:recent,oldest,title'],
            'category_id' => ['integer', 'min:1'], 'tag_id' => ['integer', 'min:1'],
            'page' => ['integer', 'min:1'], 'per_page' => ['integer', 'between:1,30'],
        ]);
        $owner = $request->user('web');
        $owned = $owner->trackers()->where('type', 'journey');
        $query = (clone $owned)->with('category', 'tags');
        $status = $filters['status'] ?? 'all';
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
        $ownerCanShare = $profiles->publiclyVisible($owner);
        foreach ($page as $tracker) {
            $tracker->setAttribute('entry_sharing_permitted', $ownerCanShare && $tracker->visibility === 'shared'
                && ! $tracker->isArchived() && ! $tracker->entry_access_restricted);
        }

        return JourneyResource::collection($page)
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

    public function create(JourneyRequest $request, JourneyTrackers $journeys)
    {
        return (new JourneyResource($journeys->save($request->user('web'), $request->validated())))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id, JourneyTrackers $journeys)
    {
        $tracker = Tracker::journeys()->with('category', 'tags', 'user')->findOrFail($id);
        $ownerView = $request->query('audience') !== 'public' && $request->user('web')?->id === $tracker->user_id;
        abort_unless($ownerView || $journeys->visible($tracker, $request->user('web')), 404);

        return (new JourneyResource($tracker))->response()->header('Cache-Control', 'private, no-store');
    }

    public function update(JourneyRequest $request, int $id, JourneyTrackers $journeys)
    {
        return new JourneyResource($journeys->save($request->user('web'), $request->validated(), $id));
    }

    public function transition(Request $request, int $id, string $action, JourneyTrackers $journeys)
    {
        return new JourneyResource($journeys->transition($request->user('web'), $id, $action));
    }

    public function profile(Request $request, string $username, UserProfiles $profiles, JourneyProgress $progress)
    {
        $owner = User::where('username', $username)->firstOrFail();
        abort_unless($profiles->publiclyVisible($owner, $request->user('web')), 404);
        $restricted = ModerationAction::query()->select('target_id')->where('target_type', 'tracker')
            ->where('action_type', 'restrict_distribution')->whereNull('revoked_at')->effectiveAt(now());

        $page = $owner->trackers()->where('type', 'journey')->where('visibility', 'shared')
            ->whereNull('archived_at')->whereNotIn('id', $restricted)->with('category', 'tags')->latest('id')->paginate(12);
        $progress->addCardCounts($page, true);

        return JourneyResource::collection($page)
            ->response()->header('Cache-Control', 'private, no-store');
    }
}
