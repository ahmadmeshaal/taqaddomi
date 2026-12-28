<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\ProfileUpdateRequest;
use App\Http\Resources\User\TrackerResource;
use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Policies\SocialRelationshipPolicy;
use App\Services\Account\UserProfiles;
use App\Services\Account\UserRelationships;
use App\Services\Social\PostAccess;
use App\Services\Social\PostPresentation;
use App\Services\Tracking\HabitSchedules;
use App\Services\Tracking\JourneyProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfilePageController extends Controller
{
    public function show(
        Request $request,
        UserProfiles $profiles,
        JourneyProgress $progress,
        HabitSchedules $schedules,
    ) {
        return view('user.profile', $this->profileViewData(
            $request->user('web'),
            true,
            $request,
            $profiles,
            $progress,
            $schedules,
        ));
    }

    public function publicProfile(
        Request $request,
        string $username,
        UserProfiles $profiles,
        JourneyProgress $progress,
        HabitSchedules $schedules,
    ) {
        $user = User::where('username', $username)->firstOrFail();
        abort_unless($profiles->publiclyVisible($user, $request->user('web')), 404);

        return view('user.public-profile', $this->profileViewData(
            $user,
            false,
            $request,
            $profiles,
            $progress,
            $schedules,
        ));
    }

    public function settings(Request $request, UserProfiles $profiles)
    {
        $user = $request->user('web');

        return view('user.settings', ['settings' => $profiles->settings($user), 'profile' => $profiles->profile($user, true), 'adult' => $user->isAdult(),
            'exports' => \App\Models\Account\DataExport::where('user_id', $user->id)->latest('id')->limit(20)->get(['id', 'status', 'expires_at'])]);
    }

    public function onboarding(Request $request, UserProfiles $profiles)
    {
        $user = $request->user('web');
        $state = $profiles->settings($user)->onboarding_state ?? [];

        return view('user.onboarding', ['categories' => \App\Models\Tracking\Category::active()->orderBy('id')->get(['id', 'name_en', 'name_ar']),
            'selected' => $user->interests()->pluck('categories.id')->all(),
            'terminal' => (bool) (($state['completed'] ?? false) || ($state['skipped'] ?? false))]);
    }

    public function update(ProfileUpdateRequest $request, UserProfiles $profiles)
    {
        $profiles->update($request->user('web'), $request->validated());

        return to_route('pages.profile')->with('status', 'Profile saved');
    }

    private function profileViewData(
        User $target,
        bool $owner,
        Request $request,
        UserProfiles $profiles,
        JourneyProgress $progress,
        HabitSchedules $schedules,
    ): array {
        $query = $target->trackers()->whereIn('type', ['journey', 'habit'])->whereNull('archived_at');

        if ($owner) {
            $query->latest('created_at')->orderBy('id');
            $entriesCount = DB::table('entries')
                ->join('trackers', 'trackers.id', '=', 'entries.tracker_id')
                ->where('trackers.user_id', $target->id)
                ->whereIn('trackers.type', ['journey', 'habit'])
                ->whereNull('trackers.archived_at')
                ->count();
        } else {
            $restrictedTrackers = ModerationAction::query()->select('target_id')
                ->where('target_type', 'tracker')
                ->where('action_type', 'restrict_distribution')
                ->whereNull('revoked_at')
                ->effectiveAt(now());
            $restrictedEntries = ModerationAction::query()->select('target_id')
                ->where('target_type', 'entry')
                ->where('action_type', 'restrict_distribution')
                ->whereNull('revoked_at')
                ->effectiveAt(now());

            $query->where('visibility', 'shared')
                ->whereNotIn('id', $restrictedTrackers)
                ->latest('id');

            $entriesCount = DB::table('entries')
                ->join('trackers', 'trackers.id', '=', 'entries.tracker_id')
                ->where('trackers.user_id', $target->id)
                ->whereIn('trackers.type', ['journey', 'habit'])
                ->where('trackers.visibility', 'shared')
                ->whereNull('trackers.archived_at')
                ->where('entries.visibility', 'shared')
                ->whereNotIn('trackers.id', $restrictedTrackers)
                ->whereNotIn('entries.id', $restrictedEntries)
                ->count();
        }

        $trackers = $query->with('category', 'tags')->paginate(12)->withQueryString();
        $progress->addCardCounts($trackers, ! $owner);
        $schedules->loadFor($trackers->getCollection());
        $trackers->through(fn ($tracker) => (new TrackerResource($tracker))->resolve($request));
        $viewer = $request->user('web');
        $relationships = app(UserRelationships::class);
        $canFollow = ! $owner && $viewer && app(SocialRelationshipPolicy::class)->followUser($viewer, $target);
        $tab = in_array($request->query('tab'), ['posts', 'about'], true) ? $request->query('tab') : 'trackers';
        $postViewer = ! $owner && $viewer?->id === $target->id ? null : $viewer;
        $postQuery = app(PostAccess::class)->forAuthor($target, $postViewer);
        $posts = $tab === 'posts' ? (clone $postQuery)->with(['author', 'attachments.mediaAsset'])->latest('id')
            ->paginate(8, ['*'], 'posts_page')->withQueryString()->through(fn ($post) => app(PostPresentation::class)->card($post, $postViewer)) : null;

        return [
            'owner' => $owner,
            'profile' => $profiles->profile($target, $owner),
            'trackers' => $trackers,
            'canFollow' => $canFollow,
            'followState' => $canFollow ? $relationships->state($viewer, $target) : null,
            'profileTab' => $tab,
            'posts' => $posts,
            'stats' => [
                'trackers' => $trackers->total(),
                'entries' => $entriesCount,
                'posts' => $posts?->total() ?? $postQuery->count(),
                'followers' => $relationships->people($target, 'followers', $viewer)->count(),
                'following' => $relationships->people($target, 'following', $viewer)->count(),
            ],
        ];
    }
}
