<?php

namespace App\Services\Account;

use App\Events\UserNotificationsChanged;
use App\Models\Account\User;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Social\UserFollow;
use App\Models\Tracking\Reminder;
use App\Models\Tracking\Tracker;
use App\Services\Social\PostAccess;
use App\Services\Social\PostThreads;
use App\Services\Social\SocialAudience;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class UserNotifications
{
    public const FOLLOW = 'user.follow';
    public const REQUEST = 'user.follow_request';
    public const APPROVAL = 'user.follow_approved';
    public const TRACKER_FOLLOW = 'user.tracker_follow';
    public const REACTION = 'user.post_reaction';
    public const COMMENT = 'user.post_comment';
    public const REPLY = 'user.comment_reply';
    public const REMINDER = 'user.tracker_reminder';

    public function __construct(
        private AccountAccess $accounts,
        private PostAccess $posts,
        private PostThreads $threads,
        private SocialAudience $audience,
    ) {}

    public function enabled(User $recipient, string $channel): bool
    {
        $preferences = $recipient->settings?->notification_preferences;

        return (bool) ($preferences[$channel] ?? ($channel === 'social'));
    }

    public function follow(User $actor, User $recipient, UserFollow $edge, string $type): void
    {
        $this->social($actor, $recipient, $type, ['follow_id' => $edge->id]);
    }

    public function trackerFollow(User $actor, User $recipient, Tracker $tracker): void
    {
        $this->social($actor, $recipient, self::TRACKER_FOLLOW, ['tracker_id' => $tracker->id]);
    }

    public function postInteraction(User $actor, Post $post, ?Comment $comment = null, ?Comment $parent = null): void
    {
        $recipientId = $parent?->user_id ?? $post->user_id;
        if ($actor->id === $recipientId) {
            return;
        }

        $recipient = User::find($recipientId);
        if (! $recipient || ! $this->enabled($recipient, 'social')
            || ! $this->posts->publishedFor($recipient)->whereKey($post->id)->exists()
            || ! $this->audience->visibleContributors(User::query(), $post, $recipient)->whereKey($actor->id)->exists()) {
            return;
        }

        if ($comment && ! $this->threads->comments($post, $recipient)->whereKey($comment->id)->exists()) {
            return;
        }

        $type = $parent ? self::REPLY : ($comment ? self::COMMENT : self::REACTION);
        $references = ['post_id' => $post->id];
        if ($comment) {
            $references['comment_id'] = $comment->id;
        }
        $this->social($actor, $recipient, $type, $references);
    }

    public function reminder(User $recipient, Reminder $reminder): bool
    {
        if (! $this->enabled($recipient, 'reminders') || ! $this->accounts->permits($recipient)) {
            return false;
        }

        return $this->store($recipient, self::REMINDER, [
            'tracker_id' => $reminder->tracker_id,
            'scheduled_at' => $reminder->next_run_at->toDateTimeString(),
        ]);
    }

    private function social(User $actor, User $recipient, string $type, array $references): void
    {
        if ($actor->id === $recipient->id || ! $this->accounts->permits($recipient) || ! $this->enabled($recipient, 'social')) {
            return;
        }

        $this->store($recipient, $type, ['actor_id' => $actor->id] + $references);
    }

    private function store(User $recipient, string $type, array $data): bool
    {
        $payload = json_encode($data, JSON_THROW_ON_ERROR);
        // The notification primary key is also the event receipt, so concurrent retries share one row.
        $id = Uuid::uuid5(Uuid::NAMESPACE_URL, "taqaddomi:{$recipient->id}:{$type}:{$payload}")->toString();
        $now = now();

        $inserted = DB::table('notifications')->insertOrIgnore([
            'id' => $id, 'type' => $type, 'notifiable_type' => $recipient->getMorphClass(),
            'notifiable_id' => $recipient->id, 'data' => $payload, 'created_at' => $now, 'updated_at' => $now,
        ]) === 1;
        if ($inserted) {
            UserNotificationsChanged::publish($recipient, $id);
        }

        return $inserted;
    }
}
