<?php

namespace App\Http\Resources\User;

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
            'day' => $day,
            'category' => $this->category?->only(['id', 'name_en', 'name_ar']),
            'tags' => $this->tags->map->only(['id', 'name']),
            'owner' => $request->user('web')?->id === $this->user_id,
        ];
    }
}
