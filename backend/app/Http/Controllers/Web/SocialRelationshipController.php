<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\SocialActionRequest;
use App\Models\Account\User;
use App\Policies\SocialRelationshipPolicy;
use App\Services\Account\AccountAccess;
use App\Services\Account\SocialBlocks;
use App\Services\Account\UserProfiles;
use App\Services\Account\UserRelationships;
use App\Services\Admin\ModerationContentAccess;
use App\Services\Social\PostAccess;
use App\Services\Social\PostPresentation;
use App\Services\Tracking\ManageTrackers;
use App\Services\Tracking\TrackerFollows;
use Illuminate\Http\Request;

class SocialRelationshipController extends Controller
{
    public function lookup(Request $request)
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:24', 'regex:/^[a-z0-9_.-]+$/i']]);

        return to_route('pages.relationships.person', strtolower($data['username']));
    }

    public function trackers(Request $request, ManageTrackers $access, AccountAccess $accounts)
    {
        $actor = $request->user('web');
        $trackers = $actor->followedTrackers()->whereHas('user', $accounts->restrictToPermitted(...))
            ->with('user')->orderBy('trackers.id')->paginate(15)
            ->through(fn ($tracker) => [
                'id' => $tracker->id,
                'title' => $access->visible($tracker, $actor) && ! app(ModerationContentAccess::class)->restricted($tracker) ? $tracker->title : null,
            ]);

        return response()->view('user.social.trackers', compact('trackers'))->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, UserRelationships $relationships, UserProfiles $profiles, string $section = 'followers')
    {
        $actor = $request->user('web');
        $sections = [
            'followers' => $this->label('Followers', 'المتابعون'),
            'following' => $this->label('Following', 'المتابَعون'),
            'incoming' => $this->label('Received requests', 'الطلبات الواردة'),
            'outgoing' => $this->label('Sent requests', 'الطلبات المرسلة'),
            'blocked' => $this->label('Blocked accounts', 'الحسابات المحظورة'),
        ];
        abort_unless(isset($sections[$section]), 404);
        $query = $section === 'blocked' ? $actor->blockedUsers() : $relationships->people($actor, $section, $actor);
        $people = $query->orderBy('users.id')->paginate(15)->through(function (User $person) use ($actor, $section, $profiles) {
            $actions = match ($section) {
                'followers' => ['remove'],
                'following' => ['unfollow'],
                'incoming' => ['accept', 'reject'],
                'outgoing' => ['cancel'],
                'blocked' => ['unblock'],
            };
            if ($section !== 'blocked') {
                $actions[] = 'block';
            }

            return [
                'username' => $person->username,
                'profile_url' => $section === 'blocked' ? null : ($profiles->publiclyVisible($person, $actor)
                    ? route('pages.public-profile', $person->username)
                    : route('pages.relationships.person', $person->username)),
                'actions' => array_map(fn (string $action) => [
                    'url' => route('pages.relationships.change', ['target' => $person->username, 'operation' => $action]),
                    'label' => $this->actionLabel($action), 'primary' => $action === 'accept',
                ], $actions),
            ];
        });

        return response()->view('user.social.relationships', ['title' => $sections[$section], 'sections' => $sections, 'section' => $section, 'people' => $people])
            ->header('Cache-Control', 'private, no-store');
    }

    public function person(Request $request, string $username, SocialRelationshipPolicy $policy, UserRelationships $relationships, UserProfiles $profiles)
    {
        $actor = $request->user('web');
        $target = User::where('username', $username)->firstOrFail();
        abort_unless($policy->followUser($actor, $target), 404);
        if ($profiles->publiclyVisible($target, $actor)) {
            return to_route('pages.public-profile', $target->username);
        }

        $state = $relationships->state($actor, $target);
        $shared = [];
        $posts = null;
        if ($state === 'accepted') {
            $shared = $profiles->profile($target);
            // Private photos and content remain on their existing protected routes.
            $shared = array_intersect_key($shared, array_flip(['bio', 'occupation', 'country', 'city', 'external_links', 'interests']));
            $posts = app(PostAccess::class)->forAuthor($target, $actor)->with(['author', 'attachments.mediaAsset'])
                ->latest('id')->paginate(8)->through(fn ($post) => app(PostPresentation::class)->card($post, $actor));
        }

        return response()->view('user.social.person', compact('target', 'state', 'shared', 'posts'))->header('Cache-Control', 'private, no-store');
    }

    public function change(SocialActionRequest $request, string $target, SocialBlocks $blocks, UserRelationships $relationships)
    {
        $actor = $request->user('web');
        $person = User::where('username', $target)->firstOrFail();
        $action = $request->validated('operation');
        if (in_array($action, ['block', 'unblock'], true)) {
            $blocks->change($actor, $person->id, $action === 'block');

            return to_route('pages.relationships', ['section' => 'blocked']);
        }

        $state = $relationships->change($actor, $person->id, $action);
        $section = match ($action) {
            'follow' => $state === 'accepted' ? 'following' : 'outgoing',
            'cancel' => 'outgoing',
            'unfollow' => 'following',
            'remove' => 'followers',
            default => 'incoming',
        };

        return to_route('pages.relationships', ['section' => $section]);
    }

    public function tracker(SocialActionRequest $request, int $tracker, TrackerFollows $follows)
    {
        $action = $request->validated('operation');
        abort_unless(in_array($action, ['follow', 'unfollow'], true), 404);
        $follows->change($request->user('web'), $tracker, $action === 'follow');

        return to_route($action === 'follow' ? 'pages.public-tracker' : 'pages.relationships.trackers',
            $action === 'follow' ? ['id' => $tracker] : []);
    }

    private function actionLabel(string $action): string
    {
        return match ($action) {
            'accept' => $this->label('Accept', 'قبول'),
            'reject' => $this->label('Reject', 'رفض'),
            'cancel' => $this->label('Cancel request', 'إلغاء الطلب'),
            'remove' => $this->label('Remove follower', 'إزالة المتابع'),
            'unfollow' => $this->label('Unfollow', 'إلغاء المتابعة'),
            'block' => $this->label('Block', 'حظر'),
            'unblock' => $this->label('Unblock', 'إلغاء الحظر'),
        };
    }

    private function label(string $en, string $ar): string
    {
        return app()->isLocale('ar') ? $ar : $en;
    }
}
