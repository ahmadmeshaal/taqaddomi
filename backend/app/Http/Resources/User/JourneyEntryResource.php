<?php

namespace App\Http\Resources\User;

use App\Models\Media\EntryMedia;
use App\Services\Tracking\JourneyEntryMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JourneyEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $public = $request->query('audience') === 'public';
        $owner = ! $public && $request->user('web')?->id === $this->tracker->user_id;

        return [
            'id' => $this->id,
            'tracker_id' => $this->tracker_id,
            'title' => $this->title,
            'content' => $this->content,
            'activity_date' => $this->activity_date->toDateString(),
            'activity_timezone' => $this->activity_timezone,
            'created_at' => $this->created_at?->utc()->toISOString(),
            'updated_at' => $this->updated_at?->utc()->toISOString(),
            'duration_minutes' => $this->duration_minutes,
            'visibility' => $this->visibility === 'shared' ? 'public' : 'private',
            'editable' => $owner && $this->tracker->status === 'active' && ! $this->tracker->isArchived(),
            'attachments' => $this->attachments->map(function (EntryMedia $attachment) use ($public) {
                if ($attachment->external_url !== null
                    && filter_var($attachment->external_url, FILTER_VALIDATE_URL)
                    && in_array(strtolower((string) parse_url($attachment->external_url, PHP_URL_SCHEME)), ['http', 'https'])) {
                    return ['id' => $attachment->id, 'type' => 'link', 'url' => $attachment->external_url];
                }
                $asset = $attachment->mediaAsset;
                if ($asset && app(JourneyEntryMedia::class)->deliverable($asset, $this->tracker->user_id)) {
                    return ['id' => $attachment->id, 'type' => str_starts_with($asset->mime_type, 'video/') ? 'video' : 'image',
                        'mime_type' => $asset->mime_type,
                        'url' => route('user.trackers.entries.media', [$this->tracker_id, $this->id, $attachment->id], false).($public ? '?audience=public' : '')];
                }

                return null;
            })->filter()->values(),
        ] + ($this->tracker->isHabit() ? ['check_in' => $this->is_habit_check_in]
            + ($owner ? [
                'backdated' => $this->activity_date->toDateString() !== $this->original_local_date?->toDateString(),
                'saved_streak_eligible' => $this->streak_eligible,
            ] : []) : []);
    }
}
