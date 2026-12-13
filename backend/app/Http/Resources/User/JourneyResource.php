<?php

namespace App\Http\Resources\User;

use App\Services\Tracking\JourneyTrackers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JourneyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $today = $this->resource->localToday();
        $viewer = $request->user('web');
        $public = $request->query('audience') === 'public' || $request->routeIs('user.trackers.profile');
        $owner = ! $public && $viewer?->id === $this->user_id;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'visibility' => $this->visibility === 'shared' ? 'public' : $this->visibility,
            'status' => $this->status,
            'archived' => $this->isArchived(),
            'start_date' => $this->start_date->toDateString(),
            'target_date' => $this->target_date?->toDateString(),
            'local_today' => $today->toDateString(),
            'day' => $this->resource->elapsedDays($today),
            'category' => $this->category?->only(['id', 'name_en', 'name_ar']),
            'tags' => $this->tags->map->only(['id', 'name']),
            'owner' => $owner,
            'can_share_entries' => $owner && ($this->entry_sharing_permitted
                ?? ($this->visibility === 'shared' && app(JourneyTrackers::class)->visible($this->resource, $viewer))),
            'entry_count' => $this->visible_entry_count,
        ];
    }
}
