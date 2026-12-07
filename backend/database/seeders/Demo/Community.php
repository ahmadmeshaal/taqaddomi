<?php

namespace Database\Seeders\Demo;

use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;

final class Community
{
    public function populate(Dataset $d): void
    {
        $users = $d->publicUsers;
        $private = $d->users->first(fn ($u) => $u->isAdult() && $u->isActive() && $u->isPrivate() && $u->email_verified_at);
        $count = $users->count();
        $follows = [];
        for ($i = 0; $i < $d->count('user_follows'); $i++) {
            $from = $users[$i % $count];
            $pending = $i < $count && $i % 5 === 0;
            $to = $pending ? $private : $users[($i + 1 + intdiv($i, $count)) % $count];
            $follows[] = ['follower_id' => $from->id, 'following_id' => $to->id,
                'status' => $pending ? 'pending' : 'accepted', 'accepted_at' => $pending ? null : $d->ago(31)] + $d->stamp(32);
        }
        $d->insert('user_follows', $follows);
        // Reserve a separate private account for blocks so these pairs have no other interactions.
        $blocker = $d->users->first(fn ($u) => $u->isPrivate() && $u->id !== $private->id && $u->isAdult() && $u->email_verified_at && $u->isActive());
        if (! $blocker) {
            $blocker = $private;
        }
        $candidates = $users->filter(fn ($u) => ! collect($follows)->contains(fn ($f) => $f['follower_id'] === $u->id && $f['following_id'] === $blocker->id));
        foreach ($candidates->take($d->count('blocks')) as $other) {
            $blocker->blockedUsers()->attach($other, $d->stamp(2));
        }
        $rows = [];
        foreach ($users as $i => $user) {
            foreach ($d->publicTrackers as $j => $tracker) {
                if (($i + $j) % 3 || $tracker->user_id === $user->id) {
                    continue;
                }
                $rows[] = ['user_id' => $user->id, 'tracker_id' => $tracker->id] + $d->stamp(28);
                if (count($rows) === $d->count('tracker_follows')) {
                    break 2;
                }
            }
        }
        $d->insert('tracker_follows', $rows);
        $entries = Entry::shared()->with('tracker')->where('created_at', '<=', $d->ago(18))->orderBy('id')
            ->limit(intdiv(2 * $d->count('posts'), 3))->get();
        $d->posts = collect();
        for ($i = 0; $i < $d->count('posts'); $i++) {
            $entry = $entries->get($i);
            $author = $entry?->tracker->user_id ?? $users[$i % $count]->id;
            $topic = $entry?->tracker->title ?? Persona::topic(($author - $d->users->first()->id) % 8)[1];
            $status = match ($i % 12) {
                10 => 'unpublished', 11 => 'removed', default => 'published'
            };
            $post = Post::factory()->create(['user_id' => $author, 'entry_id' => $entry?->id, 'status' => $status,
                'content' => $i % 2 ? 'خطوة جديدة في «'.$topic.'»: جربت أسلوباً أبسط وسأراجع النتيجة في الجلسة القادمة.' : 'Working on '.$topic.'. Session '.($i + 1).': a small improvement, one challenge and a question for the next practice.',
                'published_at' => $status !== 'unpublished' ? $d->ago(16) : null] + $d->stamp(16));
            if (! $entry && $i % 3 === 0) {
                $post->attachments()->forceCreate(['post_id' => $post->id, 'media_asset_id' => $i % 2 ? $d->images[$author] : null,
                    'external_url' => $i % 2 ? null : 'https://example.test/guide'] + $d->stamp(16));
            }
            if ($status === 'published') {
                $d->posts->push($post);
            }
        }
        $roots = [];
        for ($i = 0; $i < $d->count('comments'); $i++) {
            $post = $d->posts[$i % $d->posts->count()];
            $parent = $i % 3 ? null : ($roots[$post->id] ?? null);
            $comment = Comment::factory()->create(['user_id' => $users[$i % $count]->id, 'post_id' => $post->id,
                'parent_id' => $parent, 'content' => $i % 2 ? 'أعجبتني فكرة الخطوة الصغيرة. هل ساعدك تدوين الملاحظات على الاستمرار؟' : 'On your practice update #'.($i + 1).': which part was hardest, and would a shorter exercise help next time?',
                'deleted_at' => $i % 19 === 0 ? $d->ago(5) : null] + $d->stamp($parent ? 9 : 11));
            if (! $parent && ! $comment->deleted_at) {
                $roots[$post->id] = $comment->id;
            }
        }
        foreach (['reactions', 'saved_posts'] as $table) {
            $rows = [];
            for ($i = 0; $i < $d->count($table); $i++) {
                $post = $d->posts[$i % $d->posts->count()];
                $user = $users[($i % $d->posts->count() + intdiv($i, $d->posts->count())) % $count];
                $fields = $table === 'reactions' ? ['type' => ['cheer', 'applaud', 'love', 'idea', 'sad'][$i % 5]] : [];
                $rows[] = $fields + ['user_id' => $user->id, 'post_id' => $post->id] + $d->stamp(8);
            }
            $d->insert($table, $rows);
        }
        $this->messaging($d);
    }

    private function messaging(Dataset $d): void
    {
        $total = $d->count('conversations');
        $accepted = (int) floor($total * 0.75);
        $extra = $d->count('messages') - $total;
        $users = $d->publicUsers;
        for ($i = 0; $i < $total; $i++) {
            $sender = $users[$i % $users->count()];
            $recipient = $users[($i + 1 + intdiv($i, $users->count())) % $users->count()];
            $status = $i < $accepted ? 'accepted' : ($i % 3 ? 'pending' : 'declined');
            $thread = Conversation::factory()->create(['created_by' => $sender->id, 'requested_to' => $recipient->id,
                'status' => $status, 'accepted_at' => $status === 'accepted' ? $d->ago(3) : null] + $d->stamp(4));
            $length = 1 + ($i < $accepted ? intdiv($extra, $accepted) + (int) ($i < $extra % $accepted) : 0);
            $ids = [];
            for ($j = 0; $j < $length; $j++) {
                $actor = $j % 2 ? $recipient : $sender;
                $payload = match (($j + $i) % 12) {
                    0 => ['type' => 'image', 'media_asset_id' => $d->images[$actor->id], 'content' => null],
                    1 => ['type' => 'shared_post', 'shared_post_id' => $d->posts[$i % $d->posts->count()]->id, 'content' => null],
                    2 => ['type' => 'shared_tracker', 'shared_tracker_id' => $d->publicTrackers[$i % $d->publicTrackers->count()]->id, 'content' => null],
                    3 => ['type' => 'link', 'content' => 'https://example.test/notes'],
                    default => ['type' => 'text', 'content' => $j % 2 ? 'The practice project is going well.' : 'How did your project go?'],
                };
                $time = $j ? $d->ago(2)->addMinutes($j) : $d->ago(4)->addMinute();
                $ids[] = Message::factory()->create($payload + ['conversation_id' => $thread->id, 'sender_id' => $actor->id,
                    'deleted_at' => $j === 4 && $i % 7 === 0 ? $d->ago(1) : null, 'created_at' => $time, 'updated_at' => $time])->id;
            }
            $thread->participants()->updateExistingPivot($sender, ['last_read_message_id' => end($ids)]);
            if ($i % 3) {
                $thread->participants()->updateExistingPivot($recipient, ['last_read_message_id' => $i % 3 === 1 ? $ids[0] : end($ids)]);
            }
        }
    }
}
