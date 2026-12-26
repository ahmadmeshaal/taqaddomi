<?php

namespace App\Http\Resources\User;

use App\Models\Tracking\HabitRuleVersion;
use App\Services\Admin\ModerationContentAccess;
use App\Services\Tracking\ManageTrackers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrackerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $today = $this->resource->localToday();
        $viewer = $request->user('web');
        $public = $request->query('audience') === 'public' || $request->routeIs('user.trackers.profile');
        $owner = ! $public && $viewer?->id === $this->user_id;
        $habit = $this->resource->isHabit();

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
            'day' => $habit ? null : $this->resource->elapsedDays($today),
            'category' => $this->category?->only(['id', 'name_en', 'name_ar']),
            'tags' => $this->tags->map->only(['id', 'name']),
            'owner' => $owner,
            'can_share_entries' => $owner && ($this->entry_sharing_permitted
                ?? ($this->visibility === 'shared' && app(ManageTrackers::class)->visible($this->resource, $viewer))),
            'entry_count' => $this->visible_entry_count,
        ] + ($habit ? [
            'schedule' => $this->schedule($this->currentHabitSchedule, $owner),
        ] + ($owner ? [
            'can_check_in' => $this->canAcceptEntries() && $today->toDateString() >= $this->start_date->toDateString()
                && ! ($this->entry_access_restricted ?? app(ModerationContentAccess::class)->directlyRestricted($this->resource)),
            'timezone' => $this->timezone,
            'pending_schedule' => $this->schedule($this->pendingHabitSchedule, true),
        ] + ($request->routeIs('user.trackers.index', 'user.trackers.dashboard', 'pages.trackers', 'pages.add-entry') ? ['habit_progress' => $this->habit_progress] : []) : []) : []);
    }

    private function schedule(?HabitRuleVersion $rule, bool $owner): ?array
    {
        return $rule === null ? null : $rule->only(['rule_type', 'weekdays', 'frequency_period', 'target_count'])
            + ($owner ? ['effective_from' => $rule->effective_from->toDateString(),
                'effective_to' => $rule->effective_to?->toDateString()] : []);
    }
}
