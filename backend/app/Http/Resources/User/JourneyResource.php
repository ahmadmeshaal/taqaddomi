<?php

namespace App\Http\Resources\User;

use App\Services\Tracking\JourneyTrackers;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JourneyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $today = CarbonImmutable::today($this->timezone);
        $start = CarbonImmutable::parse($this->start_date->toDateString(), $this->timezone);
        $day = $today->lt($start) ? null : 1 + (int) $start->diffInDays($today);

        $viewer = $request->user('web');
        $owner = $viewer?->id === $this->user_id;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'visibility' => $this->visibility === 'shared' ? 'public' : $this->visibility,
            'status' => $this->status,
            'archived' => $this->isArchived(),
            'start_date' => $start->toDateString(),
            'target_date' => $this->target_date?->toDateString(),
            'local_today' => $today->toDateString(),
            'day' => $day,
            'category' => $this->category?->only(['id', 'name_en', 'name_ar', 'icon']),
            'tags' => $this->tags->map->only(['id', 'name']),
            'owner' => $owner,
            'can_share_entries' => $this->resource->can_share_entries
                ?? ($owner && app(JourneyTrackers::class)->visible($this->resource, $viewer)),
            $this->mergeWhen(isset($this->resource->can_add_entry), fn () => [
                'can_add_entry' => $this->resource->can_add_entry,
                'entry_count' => $this->resource->entry_count,
                'last_activity_date' => $this->resource->last_activity_date,
            ]),
        ];
    }
}
