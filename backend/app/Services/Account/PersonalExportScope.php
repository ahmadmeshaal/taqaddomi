<?php

namespace App\Services\Account;

use App\Models\Account\User;
use App\Models\Media\MediaAsset;
use App\Models\Messaging\Conversation;
use App\Models\Moderation\ModerationAction;
use App\Services\Admin\ModerationContentAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Conservative export-only projections. This does not grant messaging API access.
// U09 must extend this same export scope with its complete history authorization.
class PersonalExportScope
{
    public function authoredMessages(User $user): Collection
    {
        if (! app(AccountAccess::class)->permits($user)) {
            return collect();
        }
        $restricted = ModerationAction::where('target_type', 'message')->whereNull('revoked_at')->effectiveAt(now())->pluck('target_id');
        $rows = collect();
        $conversations = Conversation::direct()->accepted()->whereHas('participants', fn ($query) => $query->where('users.id', $user->id))
            ->where(fn ($query) => $query->where('created_by', $user->id)->orWhere('requested_to', $user->id))->get();
        foreach ($conversations as $conversation) {
            $participants = $conversation->participants;
            if ($participants->count() !== 2) {
                continue;
            }
            $other = $participants->first(fn ($participant) => $participant->id !== $user->id);
            if (! $other || ! app(AccountAccess::class)->permits($other)
                || $user->isAdult() !== $other->isAdult()) {
                continue;
            }
            if ($other->id !== ($conversation->created_by === $user->id ? $conversation->requested_to : $conversation->created_by)) {
                continue;
            }
            $blocked = DB::table('blocks')->where(fn ($query) => $query->where('blocker_id', $user->id)->where('blocked_id', $other->id))
                ->orWhere(fn ($query) => $query->where('blocker_id', $other->id)->where('blocked_id', $user->id))->exists();
            if ($blocked) {
                continue;
            }
            $messages = DB::table('messages')->where('conversation_id', $conversation->id)->where('sender_id', $user->id)
                ->whereIn('type', ['text', 'image', 'link', 'shared_post', 'shared_tracker'])
                ->whereNull('deleted_at')->whereNotIn('id', $restricted)->get(['id', 'conversation_id', 'type', 'content', 'created_at']);
            // Shared-resource references are not followed or expanded into third-party data.
            $rows = $rows->concat($messages);
        }

        return $rows;
    }

    public function media(User $user): Collection
    {
        if (! app(AccountAccess::class)->permits($user)) {
            return collect();
        }
        $allowed = collect([$user->avatar_media_id, $user->cover_media_id])->filter();
        $restrictions = app(ModerationContentAccess::class);
        foreach ($user->trackers()->with('entries.attachments')->get() as $tracker) {
            if ($restrictions->restricted($tracker)) {
                continue;
            }
            if ($tracker->cover_media_id) {
                $allowed->push($tracker->cover_media_id);
            }
            foreach ($tracker->entries as $entry) {
                if (! $restrictions->restricted($entry)) {
                    $allowed = $allowed->concat($entry->attachments->pluck('media_asset_id'));
                }
            }
        }
        foreach ($user->posts()->with('attachments', 'entry.tracker')->get() as $post) {
            if ($post->entry_id !== null && $post->entry?->tracker?->user_id !== $user->id) {
                continue;
            }
            if (! $restrictions->restricted($post)) {
                $allowed = $allowed->concat($post->attachments->pluck('media_asset_id'));
            }
        }
        // Only attachments on currently accessible authored messages are eligible.
        $messages = $this->authoredMessages($user)->pluck('id');
        $allowed = $allowed->concat(DB::table('messages')->whereIn('id', $messages)->whereNotNull('media_asset_id')->pluck('media_asset_id'));
        $deniedMessageMedia = DB::table('messages')->where('sender_id', $user->id)->whereNotIn('id', $messages)->whereNotNull('media_asset_id')->pluck('media_asset_id');

        return MediaAsset::where('uploaded_by', $user->id)->whereIn('id', $allowed->unique())->whereNotIn('id', $deniedMessageMedia)
            ->where('storage_disk', 'local')->where('processing_status', 'ready')->get();
    }

    public function permitsManifest(User $user, array $messageIds, array $mediaIds): bool
    {
        return (! $messageIds || array_diff($messageIds, $this->authoredMessages($user)->pluck('id')->all()) === [])
            && (! $mediaIds || array_diff($mediaIds, $this->media($user)->pluck('id')->all()) === []);
    }
}
