<?php

namespace Database\Seeders\Demo;

use App\Models\AI\AiInsight;
use App\Models\AI\AiUsageLog;
use App\Models\Tracking\Category;
use App\Models\Tracking\Entry;
use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Reminder;
use App\Models\Tracking\Tag;
use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;

final class Learning
{
    public function populate(Dataset $d): void
    {
        $d->trackers = collect();
        $categories = Category::active()->get()->keyBy('slug');
        $tags = Tag::active()->whereIn('slug', ['laravel', 'reading'])->orderBy('slug')->get();
        for ($i = 0; $i < $d->count('trackers'); $i++) {
            $owner = $d->publicUsers[$i % $d->publicUsers->count()];
            $topic = Persona::topic(($owner->id - $d->users->first()->id) % 8);
            $habit = $i % 5 >= 3;
            $finished = $i % 20 >= 16;
            $archived = $i % 10 === 9;
            $age = min(150 - $i % 60, (int) $owner->created_at->diffInDays($d->reference) - 5);
            $tracker = Tracker::factory()->create(['user_id' => $owner->id, 'category_id' => ($categories->get($topic[0]) ?? $categories->get('reading'))?->id,
                'cover_media_id' => $d->images[$owner->id], 'type' => $habit ? 'habit' : 'journey',
                'title' => $habit ? ($i % 2 ? $topic[4] : $topic[3]) : $topic[$i % 2 ? 2 : 1],
                'description' => $topic[3].'. '.$topic[4].'. A fictional practice journal with rest days and review sessions.',
                'start_date' => $d->ago($age), 'timezone' => $i % 2 ? 'Asia/Amman' : 'UTC',
                'visibility' => $i % 4 ? 'shared' : 'private', 'status' => $finished ? 'completed' : 'active',
                'completed_at' => $finished ? $d->ago(6) : null, 'completed_on' => $finished ? $d->ago(6) : null,
                'archived_at' => $archived ? $d->ago(4) : null, 'created_at' => $d->ago($age),
                'updated_at' => $d->ago($archived ? 4 : ($finished ? 6 : $age))]);
            $d->trackers->push($tracker);
            if ($tag = $tags->get($i % 2)) {
                $tracker->tags()->attach($tag, $d->stamp($age));
            }
            $events = [[$age, null, 'active']];
            if ($i === 0) {
                $events[] = [78, 'active', 'completed'];
                $events[] = [75, 'completed', 'active'];
            }
            if ($finished) {
                $events[] = [6, 'active', 'completed'];
            }
            if ($archived) {
                $events[] = [4, $tracker->status, 'archived_'.$tracker->status];
            }
            foreach ($events as [$days, $before, $after]) {
                TrackerStatusEvent::factory()->create(['tracker_id' => $tracker->id, 'old_status' => $before,
                    'new_status' => $after, 'occurred_at' => $d->ago($days), 'effective_date' => $d->ago($days)]);
            }
            if ($habit) {
                $changed = $i % 3 === 0;
                if ($changed) {
                    HabitRuleVersion::factory()->create(['tracker_id' => $tracker->id, 'effective_from' => $d->ago($age),
                        'effective_to' => $d->ago(30)] + $d->stamp($age));
                }
                $rule = match ($i % 4) {
                    0 => ['rule_type' => 'weekdays', 'weekdays' => [0, 2, 4]],
                    1 => ['rule_type' => 'frequency', 'frequency_period' => 'week', 'target_count' => 3],
                    2 => ['rule_type' => 'frequency', 'frequency_period' => 'month', 'target_count' => 8],
                    default => ['rule_type' => 'daily'],
                };
                HabitRuleVersion::factory()->create($rule + ['tracker_id' => $tracker->id,
                    'effective_from' => $d->ago($changed ? 30 : $age)] + $d->stamp($changed ? 30 : $age));
            }
        }
        $d->publicTrackers = $d->trackers->where('visibility', 'shared')->values();
        $rows = [];
        $pool = $d->trackers->reject(fn ($t, $index) => $index % 13 === 12 || $t->user_id === $d->publicUsers->last()->id)->values();
        for ($i = 0; $i < $d->count('entries'); $i++) {
            $t = $pool[$i % $pool->count()];
            $round = intdiv($i, $pool->count());
            $days = $i % 5 === 0 ? 21 + $round % 100 : ($i + $round) % 135;
            if ($t->id === $pool->first()->id) {
                $days = $round % 12;
            }
            if ($t->user_id === $d->publicUsers[1]->id) {
                $days += 8;
            }
            if ($t->archived_at || $t->completed_at) {
                $days = max(8, $days);
            }
            $days = min((int) $t->created_at->diffInDays($d->reference) - 2, $days);
            if ($t->id === $pool->first()->id && $days >= 75 && $days <= 78) {
                $days = 74;
            }
            $logged = $d->ago($days);
            $backdated = $i % 7 === 0;
            $rows[] = ['tracker_id' => $t->id, 'activity_date' => $logged->subDays($backdated ? 1 : 0)->toDateString(),
                'original_local_date' => $logged->toDateString(), 'activity_timezone' => $t->timezone,
                'streak_eligible' => ! $backdated, 'visibility' => $t->visibility === 'shared' && $i % 6 ? 'shared' : 'private',
                'duration_minutes' => $i % 4 ? 15 + $i % 60 : null, 'title' => $i % 3 ? null : 'Practice notes',
                'content' => ($i % 2 ? 'راجعت خطوة اليوم في «'.$t->title.'» وحددت تجربة الغد.' : 'Session '.($round + 1).' for '.$t->title.': compared the result, noted a challenge and planned the next exercise.')] + $d->stamp($days);
            if (count($rows) >= 500) {
                $d->insert('entries', $rows);
                $rows = [];
            }
        }
        $d->insert('entries', $rows);
        foreach (Entry::with('tracker')->orderBy('id')->limit(12)->get() as $i => $entry) {
            $entry->attachments()->forceCreate(['entry_id' => $entry->id, 'media_asset_id' => $i % 2 ? $d->images[$entry->tracker->user_id] : null,
                'external_url' => $i % 2 ? null : 'https://example.test/practice'] + ['created_at' => $entry->created_at, 'updated_at' => $entry->created_at]);
        }
        $this->automationFixtures($d);
    }

    private function automationFixtures(Dataset $d): void
    {
        for ($i = 0; $i < $d->count('reminders'); $i++) {
            $t = $d->trackers[$i % $d->trackers->count()];
            $active = $t->canAcceptEntries() && $i % 3 !== 0;
            $due = $d->reference->setTimezone($t->timezone)->addDays($i % 2)->setTime(9, 0);
            Reminder::factory()->create(['tracker_id' => $t->id, 'user_id' => $t->user_id, 'timezone' => $t->timezone,
                'is_active' => $active, 'next_run_at' => $active ? $due->utc() : null,
                'schedule' => $i % 2 ? ['type' => 'daily'] : ['type' => 'weekdays', 'weekdays' => [$due->dayOfWeek]],
                'last_sent_at' => $active ? $d->ago(7) : null] + $d->stamp(8));
        }
        for ($i = 0; $i < $d->count('ai_usage_logs'); $i++) {
            $t = $d->trackers[$i % $d->trackers->count()];
            $status = ['completed', 'pending', 'failed', 'processing', 'completed'][$i % 5];
            $type = ['progress_analysis', 'weekly_recap', 'monthly_recap', 'writing_assistant'][$i % 4];
            $days = $i % 28;
            if ($i < $d->count('ai_insights')) {
                AiInsight::factory()->create(['user_id' => $t->user_id, 'tracker_id' => $i % 3 ? $t->id : null,
                    'type' => $type, 'status' => $status, 'result' => $status === 'completed' ? ['synthetic' => true, 'summary' => 'Review your practice notes.'] : null,
                    'generated_at' => $status === 'completed' ? $d->ago($days) : null, 'error_code' => $status === 'failed' ? 'demo_timeout' : null] + $d->stamp($days));
            }
            AiUsageLog::factory()->create(['user_id' => $t->user_id, 'feature_type' => $type, 'status' => $status,
                'request_id' => fake()->uuid(), 'provider' => 'synthetic', 'error_code' => $status === 'failed' ? 'timeout' : null,
                'model' => 'fixture-only', 'input_tokens' => $status === 'completed' ? 125 : null,
                'output_tokens' => $status === 'completed' ? 42 : null, 'duration_ms' => $status === 'completed' ? 240 + $i : null,
                'estimated_cost' => $i % 5 === 0 ? '0.001235' : null, 'cost_currency' => $i % 5 === 0 ? 'USD' : null] + $d->stamp($days));
        }
    }
}
