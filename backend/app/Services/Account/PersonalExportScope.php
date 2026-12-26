<?php

namespace App\Services\Account;

use App\Models\Account\User;
use App\Models\Media\MediaAsset;
use App\Models\Messaging\Conversation;
use App\Models\Moderation\ModerationAction;
use App\Models\Tracking\Entry;
use App\Services\Admin\ModerationContentAccess;
use App\Services\Tracking\JourneyEntryAccess;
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

    public function trackingEntries(User $user): Collection
    {
        if (! app(AccountAccess::class)->permits($user)) {
            return collect();
        }
        $restrictions = app(ModerationContentAccess::class);
        $access = app(JourneyEntryAccess::class);

        return $user->trackers()->with(['entries' => fn ($query) => $query
            ->whereNotIn('entries.id', $access->restrictedEntries())->with('attachments')])->get()
            ->reject(fn ($tracker) => $restrictions->restricted($tracker))
            ->flatMap(fn ($tracker) => $tracker->entries)->map(fn (Entry $entry) => $entry->only([
                'id', 'tracker_id', 'title', 'content', 'activity_date', 'original_local_date',
                'activity_timezone', 'duration_minutes', 'visibility', 'streak_eligible', 'is_habit_check_in', 'created_at', 'updated_at',
            ]) + ['links' => $entry->attachments->pluck('external_url')->filter()->values()->all()]);
    }

    public function habitRules(User $user): Collection
    {
        $restricted = app(JourneyEntryAccess::class)->restrictedTargets('tracker');

        return DB::table('habit_rule_versions')->join('trackers', 'trackers.id', '=', 'habit_rule_versions.tracker_id')
            ->where('trackers.user_id', $user->id)->where('trackers.type', 'habit')->whereNotIn('trackers.id', $restricted)
            ->get(['habit_rule_versions.id', 'tracker_id', 'rule_type', 'weekdays', 'frequency_period',
                'target_count', 'effective_from', 'effective_to'])->map(fn (object $rule) => (array) $rule);
    }

    public function entryManifest(Collection $entries): array
    {
        return $entries->mapWithKeys(fn ($entry) => [$entry['id'] => hash('sha256', json_encode($entry, JSON_THROW_ON_ERROR))])->all();
    }

    public function permitsManifest(User $user, array $messageIds, array $mediaIds, ?array $entries = null, ?array $habitRules = null): bool
    {
        return (! $entries || array_diff_assoc($entries, $this->entryManifest($this->trackingEntries($user))) === [])
            && (! $habitRules || array_diff_assoc($habitRules, $this->entryManifest($this->habitRules($user))) === [])
            && (! $messageIds || array_diff($messageIds, $this->authoredMessages($user)->pluck('id')->all()) === [])
            && (! $mediaIds || array_diff($mediaIds, $this->media($user)->pluck('id')->all()) === []);
    }
}
