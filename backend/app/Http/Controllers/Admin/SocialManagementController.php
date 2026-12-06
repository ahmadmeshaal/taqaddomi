<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Services\Admin\AdminSessionService;
use App\Services\Admin\ContentModerationService;
use App\Services\Admin\ModerationContentAccess;
use App\Services\Admin\SocialContentLocks;
use App\Services\Admin\SocialManagementQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SocialManagementController extends Controller
{
    public function handle(Request $request, SocialManagementQueries $queries, ModerationContentAccess $access)
    {
        return DB::transaction(function () use ($request, $queries, $access) {
            app(AdminSessionService::class)->lockCurrentActor($request);
            $kind = $request->route('social_kind');
            $operation = $request->route('social_operation');
            $id = $request->route('social_id');
            $comment = $kind === 'comments';
            $type = $comment ? 'comment' : 'post';
            if (in_array($operation, ['restrict', 'restore'], true)) {
                return $this->ok(app(ContentModerationService::class)->apply($request, $type, (int) $id, $operation));
            }
            $request->validate(['report_id' => ['sometimes', 'integer', 'min:1']]);
            if ($id !== null) {
                [$resource] = app(SocialContentLocks::class)->lock($type, (int) $id);
                Gate::forUser($request->user('admin'))->authorize('view', $resource);
                $level = $access->level($request, $resource);
                if ($operation === 'show') {
                    $body = $level === 'metadata_only' ? null : ($comment ? Comment::whereKey($id)->value('content') : Post::whereKey($id)->value('content'));

                    return $this->ok(['id' => $resource->id, 'content_access' => $level, 'content' => $body,
                        'directly_restricted' => $access->directlyRestricted($resource), 'effectively_restricted' => $access->restricted($resource),
                        'distribution_eligible' => $access->publicContent($resource)]
                        + ($comment ? ['is_deleted' => $resource->trashed(), 'comment_type' => $resource->parent_id === null ? 'top_level' : 'reply']
                            : ['post_type' => $resource->entry_id === null ? 'standalone' : 'entry_linked', 'status' => $resource->status]));
                }
                if ($operation === 'moderation-history') {
                    Gate::forUser($request->user('admin'))->authorize('moderation.actions.view');

                    return $this->ok($this->page($access->actions($type, (int) $id)->orderByDesc('id'), $request,
                        fn ($row) => $row->only(['id', 'action_type', 'status', 'issuer_role', 'starts_at', 'ends_at', 'revoked_at'])));
                }
                abort_if($level === 'metadata_only', 404);
                if ($operation === 'comments' || $operation === 'replies') {
                    Gate::forUser($request->user('admin'))->authorize('comments.view_moderation');
                    // A parent report does not authorize child evidence or comment authors.
                    abort_unless($access->publicContent($resource), 404);
                    if ($operation === 'replies') {
                        abort_if($resource->parent_id !== null, 409);
                    }
                    $query = $queries->comments()->where($operation === 'comments' ? 'post_id' : 'parent_id', $resource->id);

                    return $this->ok($this->page($queries->annotate($this->filters($query, $request, true), true), $request, fn ($row) => $queries->metadata($row)));
                }
                if ($operation === 'media') {
                    return $this->ok($this->page($resource->attachments()->with('mediaAsset'), $request, fn ($row) => [
                        'id' => $row->id, 'sort_order' => $row->sort_order, 'source_type' => $row->media_asset_id ? 'asset' : 'external_link',
                        'asset' => $row->mediaAsset?->only(['id', 'mime_type', 'size_bytes', 'processing_status'])]));
                }
                if ($operation === 'reactions') {
                    $counts = DB::table('reactions')->where('post_id', $id)->select('type')->selectRaw('COUNT(*) as total')->groupBy('type')->pluck('total', 'type');

                    return $this->ok(['total_reactions' => (int) $counts->sum(), 'distribution' => collect(['cheer', 'applaud', 'love', 'idea', 'sad'])
                        ->map(fn ($type) => ['type' => $type, 'count' => (int) ($counts[$type] ?? 0)])->all()]);
                }
            }
            if ($operation === 'statistics') {
                return $this->ok($this->statistics($request, $queries, $comment));
            }
            abort_if($request->has('report_id'), 422);
            $query = $this->filters($comment ? $queries->comments() : $queries->posts(), $request, $comment);

            return $this->ok($this->page($queries->annotate($query, $comment), $request, fn ($row) => $queries->metadata($row)));
        });
    }

    private function filters($query, Request $request, bool $comment)
    {
        $rules = ['search' => ['sometimes', 'regex:/^[0-9]+$/D'], 'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'sort_by' => ['sometimes', Rule::in($comment ? ['id', 'created_at'] : ['id', 'created_at', 'published_at', 'status'])],
            'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])], 'created_from' => ['sometimes', 'date_format:Y-m-d'], 'created_to' => ['sometimes', 'date_format:Y-m-d'],
            'report_id' => ['prohibited']];
        $rules['moderation_status'] = ['sometimes', Rule::in(['restricted', 'unrestricted'])];
        $rules += $comment ? ['post_id' => ['sometimes', 'integer', 'min:1'], 'comment_type' => ['sometimes', Rule::in(['top_level', 'reply'])]]
            : ['post_type' => ['sometimes', Rule::in(['standalone', 'entry_linked'])], 'status' => ['sometimes', Rule::in(['published', 'unpublished', 'removed'])],
                'published_from' => ['sometimes', 'date_format:Y-m-d'], 'published_to' => ['sometimes', 'date_format:Y-m-d']];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)) !== [], 422);
        if (isset($data['moderation_status'])) {
            $table = $comment ? 'comments' : 'posts';
            $annotation = app(SocialManagementQueries::class)->annotate((clone $query)->reorder(), $comment);
            $ids = DB::query()->fromSub($annotation, 'candidate')->where('restriction_count', $data['moderation_status'] === 'restricted' ? '>' : '=', 0)->select('id');
            $query->whereIn($table.'.id', $ids);
        }
        if (isset($data['search'])) {
            $query->whereKey((int) $data['search']);
        }
        foreach (['created', 'published'] as $date) {
            if (isset($data[$date.'_from'])) {
                $query->whereDate($date.'_at', '>=', $data[$date.'_from']);
            }
            if (isset($data[$date.'_to'])) {
                $query->whereDate($date.'_at', '<=', $data[$date.'_to']);
            }
        }
        if (isset($data['post_type'])) {
            $query->whereNull('entry_id', not: $data['post_type'] === 'entry_linked');
        }
        if (isset($data['comment_type'])) {
            $query->whereNull('parent_id', not: $data['comment_type'] === 'reply');
        }
        foreach (['status', 'post_id'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }

        return $query->orderBy($data['sort_by'] ?? 'created_at', $data['sort_direction'] ?? 'desc')->orderByDesc('id');
    }

    private function statistics(Request $request, SocialManagementQueries $queries, bool $comment): array
    {
        $period = $request->validate(['created_from' => ['sometimes', 'date_format:Y-m-d'], 'created_to' => ['sometimes', 'date_format:Y-m-d']]);
        abort_if(array_diff(array_keys($request->query()), array_keys($period)) !== [], 422);
        $base = $comment ? Comment::withTrashed() : Post::query();
        $from = $period['created_from'] ?? today()->subDays(29)->toDateString();
        $to = $period['created_to'] ?? today()->toDateString();
        $type = $comment ? 'comment' : 'post';
        $annotated = $queries->annotate((clone $base)->select($comment ? ['comments.id', 'comments.user_id', 'comments.post_id', 'comments.parent_id']
            : ['posts.id', 'posts.user_id', 'posts.entry_id']), $comment)->reorder();
        $effective = DB::query()->fromSub($annotated, 'retained')->where('restriction_count', '>', 0)->count();
        $inherited = DB::query()->fromSub(clone $annotated, 'retained')->whereColumn('restriction_count', '>', 'direct_restrictions_count')->count();
        $data = ['total_retained' => (clone $base)->count(), 'created_during_period' => (clone $base)->whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)->count(),
            'period' => ['created_from' => $from, 'created_to' => $to], 'effectively_restricted_by_actions' => $effective,
            'affected_by_inherited_actions' => $inherited,
            'directly_restricted' => ModerationAction::where('target_type', $type)->where('action_type', ModerationContentAccess::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now())->distinct()->count('target_id'),
            'with_open_reports' => (clone $base)->whereIn('id', Report::where('reportable_type', $type)->whereIn('status', ['pending', 'under_review'])->whereNull('resolved_at')->select('reportable_id'))->count()];

        return $data + ($comment ? ['non_deleted' => Comment::count(), 'deleted' => Comment::onlyTrashed()->count(),
            'top_level' => (clone $base)->whereNull('parent_id')->count(), 'replies' => (clone $base)->whereNotNull('parent_id')->count()]
            : ['standalone' => Post::whereNull('entry_id')->count(), 'entry_linked' => Post::whereNotNull('entry_id')->count(),
                'published' => Post::where('status', 'published')->count(), 'unpublished' => Post::where('status', 'unpublished')->count(), 'removed' => Post::where('status', 'removed')->count(),
                'surviving_comments' => Comment::count(), 'surviving_reactions' => DB::table('reactions')->count()]);
    }

    private function page($query, Request $request, callable $serialize): array
    {
        $data = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $page = $query->paginate($data['per_page'] ?? 20);

        return ['items' => $page->getCollection()->map($serialize)->all(), 'pagination' => ['current_page' => $page->currentPage(),
            'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]];
    }

    private function ok(array $data)
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
