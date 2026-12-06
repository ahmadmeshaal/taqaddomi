<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account\User;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use App\Services\Admin\ContentModerationService;
use App\Services\Admin\ModerationContentAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TrackingManagementController extends Controller
{
    public function handle(Request $request, ModerationContentAccess $access, ContentModerationService $moderation)
    {
        return DB::transaction(fn () => $this->execute($request, $access, $moderation));
    }

    private function execute(Request $request, ModerationContentAccess $access, ContentModerationService $moderation)
    {
        $kind = $request->route('tracking_kind');
        $operation = $request->route('tracking_operation');
        $id = $request->route('tracking_id');
        $entry = $kind === 'entries';
        $type = $entry ? 'entry' : 'tracker';
        if (in_array($operation, ['restrict', 'restore'], true)) {
            return $this->ok($moderation->apply($request, $type, (int) $id, $operation));
        }
        $request->validate(['report_id' => ['sometimes', 'integer', 'min:1']]);
        if ($id !== null) {
            $trackerId = $entry ? Entry::whereKey($id)->value('tracker_id') : $id;
            $ownerId = Tracker::whereKey($trackerId)->value('user_id');
            User::query()->lockForUpdate()->findOrFail($ownerId);
            Tracker::query()->lockForUpdate()->findOrFail($trackerId);
            if ($entry) {
                Entry::query()->lockForUpdate()->findOrFail($id);
            }
            $resource = $entry ? Entry::with('tracker.user')->select(['id', 'tracker_id', 'visibility'])->findOrFail($id)
                : Tracker::with('user')->select(['id', 'user_id', 'type', 'status', 'visibility', 'archived_at', 'timezone'])->findOrFail($id);
            Gate::forUser($request->user('admin'))->authorize('view', $resource);
            $level = $access->level($request, $resource);
            if ($operation === 'show') {
                if ($level !== 'metadata_only') {
                    $resource = $entry ? Entry::findOrFail($id) : Tracker::findOrFail($id);
                }

                return $this->ok($this->serialize($resource, $level, $access));
            }
            if ($operation === 'moderation-history') {
                Gate::forUser($request->user('admin'))->authorize('moderation.actions.view');

                return $this->ok($this->page($access->actions($type, $resource->id)->orderByDesc('id'), $request,
                    fn ($row) => $row->only(['id', 'action_type', 'status', 'issuer_role', 'starts_at', 'ends_at', 'revoked_at'])));
            }
            abort_if($level === 'metadata_only', 404);
            if ($operation === 'entries') {
                Gate::forUser($request->user('admin'))->authorize('entries.view_moderation');
                // A tracker report does not authorize its private child entries.
                $query = $this->annotate($this->publicEntries()->where('tracker_id', $resource->id), true);

                return $this->ok($this->page($query->orderByDesc('id'), $request,
                    fn ($row) => $this->serialize($row, 'metadata_only', $access)));
            }
            if ($operation === 'lifecycle-history') {
                return $this->ok($this->page($resource->statusEvents()->orderByDesc('id'), $request,
                    fn ($row) => $row->only(['id', 'old_status', 'new_status', 'effective_date', 'occurred_at'])));
            }
            if ($operation === 'habit-rules') {
                abort_unless($resource->isHabit(), 409);
                $date = now($resource->timezone)->toDateString();

                return $this->ok($this->page($resource->habitRules()->orderByDesc('effective_from'), $request,
                    fn ($row) => $row->only(['id', 'rule_type', 'weekdays', 'frequency_period', 'target_count', 'effective_from', 'effective_to'])
                        + ['is_current' => $row->effective_from->toDateString() <= $date && ($row->effective_to === null || $row->effective_to->toDateString() > $date)]));
            }
            if ($operation === 'media') {
                return $this->ok($this->page($resource->attachments()->with('mediaAsset'), $request,
                    fn ($row) => ['id' => $row->id, 'sort_order' => $row->sort_order,
                        'source_type' => $row->media_asset_id ? 'asset' : 'external_link',
                        'asset' => $row->mediaAsset?->only(['id', 'mime_type', 'size_bytes', 'processing_status'])]));
            }
        }
        if ($operation === 'statistics') {
            $period = $request->validate(['created_from' => ['sometimes', 'date_format:Y-m-d'],
                'created_to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:created_from']]);
            $query = $entry ? Entry::query() : Tracker::query();
            $data = ['total_retained' => $query->count()];
            $start = $period['created_from'] ?? today()->subDays(29)->toDateString();
            $end = $period['created_to'] ?? today()->toDateString();
            $data += ['created_during_period' => (clone $query)->whereDate('created_at', '>=', $start)->whereDate('created_at', '<=', $end)->count(),
                'period' => ['created_from' => $start, 'created_to' => $end],
                'with_open_reports' => (clone $query)->whereIn('id', Report::query()
                    ->where('reportable_type', $type)->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at')->select('reportable_id'))->count()];
            if ($entry) {
                $data += ['journey_entries' => Entry::whereHas('tracker', fn ($q) => $q->where('type', 'journey'))->count(),
                    'habit_entries' => Entry::whereHas('tracker', fn ($q) => $q->where('type', 'habit'))->count(),
                    'entries_with_media' => Entry::has('attachments')->count()];
            } else {
                $data += ['journey_trackers' => Tracker::where('type', 'journey')->count(), 'habit_trackers' => Tracker::where('type', 'habit')->count(),
                    'active_trackers' => Tracker::active()->count(), 'completed_trackers' => Tracker::where('status', 'completed')->whereNull('archived_at')->count(),
                    'archived_trackers' => Tracker::whereNotNull('archived_at')->count(), 'retained_entries' => Entry::count()];
            }
            $data['directly_restricted'] = ModerationAction::where('target_type', $type)
                ->where('action_type', ModerationContentAccess::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now())->distinct()->count('target_id');

            return $this->ok($data);
        }
        $filters = $request->validate(['search' => ['sometimes', 'string', 'max:100'],
            'type' => ['sometimes', Rule::in(['journey', 'habit'])], 'status' => ['sometimes', Rule::in(['active', 'completed'])],
            'category_id' => ['sometimes', 'integer', 'min:1'], 'tag_id' => ['sometimes', 'integer', 'min:1'],
            'is_archived' => ['sometimes', 'boolean'], 'tracker_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort_by' => ['sometimes', Rule::in(['id', 'created_at', 'updated_at'])], 'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])]]);
        abort_if(array_diff(array_keys($request->query()), array_keys($filters)) !== [], 422);
        // Search and association filters only examine the public candidate set before pagination.
        $query = $entry ? $this->publicEntries() : $this->publicTrackers();
        foreach (['type', 'status', 'category_id'] as $field) {
            if (isset($filters[$field])) {
                $entry ? $query->whereHas('tracker', fn ($q) => $q->where($field, $filters[$field])) : $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['tracker_id'])) {
            abort_unless($entry, 422);
            $query->where('tracker_id', $filters['tracker_id']);
        }
        if (isset($filters['tag_id'])) {
            $entry ? $query->whereHas('tracker.tags', fn ($q) => $q->where('tags.id', $filters['tag_id']))
                : $query->whereHas('tags', fn ($q) => $q->where('tags.id', $filters['tag_id']));
        }
        if (isset($filters['is_archived'])) {
            $entry ? $query->whereHas('tracker', fn ($q) => $q->whereNull('archived_at', not: (bool) $filters['is_archived']))
                : $query->whereNull('archived_at', not: (bool) $filters['is_archived']);
        }
        if (isset($filters['search'])) {
            // Numeric identifiers are the only supported metadata search; private text is never queried.
            abort_unless(ctype_digit($filters['search']), 422);
            $query->whereKey((int) $filters['search']);
        }
        $query->orderBy($filters['sort_by'] ?? 'created_at', $filters['sort_direction'] ?? 'desc')->orderByDesc('id');

        return $this->ok($this->page($this->annotate($query, $entry), $request, fn ($row) => $this->serialize($row, 'metadata_only', $access)));
    }

    private function publicTrackers()
    {
        return Tracker::query()->select(['id', 'user_id', 'type', 'status', 'visibility', 'archived_at', 'created_at', 'updated_at'])
            ->where('visibility', 'shared')->whereHas('user', function ($q) {
                $q->where('account_visibility', 'public')->where('account_status', 'active')->whereNull('deactivated_at')
                    ->whereNull('deletion_requested_at')->where('date_of_birth', '<=', today()->subYearsNoOverflow(18)->toDateString());
                if (DB::getDriverName() === 'sqlite') {
                    $q->whereRaw("date(date_of_birth, '+0 days') = date_of_birth");
                }
            });
    }

    private function publicEntries()
    {
        return Entry::query()->select(['id', 'tracker_id', 'visibility', 'created_at', 'updated_at'])
            ->where('visibility', 'shared')->whereIn('tracker_id', $this->publicTrackers()->reorder()->select('id'));
    }

    private function annotate($query, bool $entry)
    {
        $trackerId = $entry ? '(SELECT tracker_id FROM entries AS source_entry WHERE source_entry.id=entries.id)' : 'trackers.id';
        $ownerId = $entry ? '(SELECT user_id FROM trackers WHERE trackers.id=entries.tracker_id)' : 'trackers.user_id';
        $actions = DB::table('moderation_actions')->where('status', 'active')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(function ($q) use ($entry, $trackerId, $ownerId) {
                $q->whereRaw("(target_type='tracker' AND target_id=$trackerId AND action_type='restrict_distribution')")
                    ->orWhereRaw("(target_type='user' AND target_id=$ownerId AND action_type IN ('ban_account','suspend_account'))");
                if ($entry) {
                    $q->orWhereRaw("(target_type='entry' AND target_id=entries.id AND action_type='restrict_distribution')");
                }
            })->selectRaw('COUNT(*)');

        return $query->selectSub($actions, 'restriction_count');
    }

    private function serialize($resource, string $level, ModerationContentAccess $access): array
    {
        $entry = $resource instanceof Entry;
        $data = ['id' => $resource->id, 'content_access' => $level,
            'title' => null, 'content' => null, 'moderation_status' => (array_key_exists('restriction_count', $resource->getAttributes())
                ? $resource->restriction_count > 0 : $access->restricted($resource)) ? 'restricted' : 'unrestricted'];
        if (! $entry) {
            $data += $resource->only(['type', 'status', 'visibility']);
            $data['is_archived'] = $resource->archived_at !== null;
        }
        if ($level !== 'metadata_only') {
            $data['title'] = $resource->title;
            $data['content'] = $entry ? $resource->content : $resource->description;
            $data += $resource->only($entry ? ['activity_date', 'created_at', 'streak_eligible'] : ['start_date', 'timezone', 'category_id']);
        }

        return $data;
    }

    private function page($query, Request $request, callable $serialize): array
    {
        $filters = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $page = $query->paginate($filters['per_page'] ?? 20);

        return ['items' => $page->getCollection()->map($serialize)->all(), 'pagination' => [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]];
    }

    private function ok(array $data)
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
