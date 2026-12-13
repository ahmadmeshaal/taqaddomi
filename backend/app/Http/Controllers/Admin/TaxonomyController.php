<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\TaxonomyManagement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TaxonomyController extends Controller
{
    public function handle(Request $request, TaxonomyManagement $taxonomy)
    {
        $taxonomy_id = $request->route('taxonomy_id');
        $kind = $request->route('taxonomy_kind');
        $operation = $request->route('taxonomy_operation');
        $category = $kind === 'categories';
        if (in_array($operation, ['create', 'update', 'activate', 'deactivate'], true)) {
            return response()->json(['success' => true, 'data' => $taxonomy->mutate($request, $kind, $taxonomy_id, $operation)], $operation === 'create' ? 201 : 200);
        }
        $query = $taxonomy->query($kind);
        if ($operation === 'show') {
            $model = $query->findOrFail($taxonomy_id);
            $data = $taxonomy->serialize($model);
            foreach (['active', 'completed', 'archived', 'journey', 'habit'] as $state) {
                $trackers = $model->trackers();
                if ($state === 'archived') {
                    $trackers->whereNotNull('archived_at');
                } elseif (in_array($state, ['journey', 'habit'], true)) {
                    $trackers->where('type', $state);
                } else {
                    $trackers->where('status', $state)->whereNull('archived_at');
                }
                $data[$state.'_trackers_count'] = $trackers->count();
            }
        } elseif ($operation === 'statistics') {
            $total = (clone $query)->count();
            $active = (clone $query)->where('is_active', true)->count();
            $used = (clone $query)->has('trackers')->count();
            $data = ['total_'.$kind => $total, 'active_'.$kind => $active, 'inactive_'.$kind => $total - $active];
            $top = fn ($count) => $taxonomy->query($kind)->orderByDesc($count)->orderBy('id')->limit(10)->get()->map(fn ($row) => $taxonomy->serialize($row))->all();
            if ($category) {
                $interested = (clone $query)->has('interestedUsers')->count();
                $data += ['categories_with_trackers' => $used, 'categories_without_trackers' => $total - $used,
                    'categories_with_interests' => $interested, 'categories_without_interests' => $total - $interested,
                    'categorized_trackers' => DB::table('trackers')->whereNotNull('category_id')->count(),
                    'uncategorized_trackers' => DB::table('trackers')->whereNull('category_id')->count(),
                    'top_categories_by_trackers' => $top('trackers_count'), 'top_categories_by_interests' => $top('interested_users_count')];
            } else {
                $associations = DB::table('tracker_tags')->count();
                $tagged = DB::table('tracker_tags')->distinct()->count('tracker_id');
                $data += ['used_tags' => $used, 'unused_tags' => $total - $used, 'tracker_tag_associations' => $associations,
                    'tagged_trackers' => $tagged, 'untagged_trackers' => DB::table('trackers')->count() - $tagged,
                    'average_tags_per_tagged_tracker' => $tagged ? round($associations / $tagged, 2) : null, 'most_used_tags' => $top('trackers_count')];
            }
        } else {
            $names = $category ? ['name_ar', 'name_en', 'slug'] : ['name', 'slug'];
            $sorts = [...$names, 'id', 'created_at', 'updated_at', 'trackers_count', ...($category ? ['interested_users_count'] : [])];
            $filters = $request->validate(['search' => ['sometimes', 'string', 'max:100'], 'is_active' => ['sometimes', 'boolean'],
                'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
                'sort_by' => ['sometimes', Rule::in($sorts)], 'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])]]);
            if (isset($filters['search'])) {
                $query->where(function ($q) use ($names, $filters) {
                    foreach ($names as $name) {
                        $q->orWhere($name, 'like', '%'.$filters['search'].'%');
                    }
                });
            }
            if (isset($filters['is_active'])) {
                $query->where('is_active', $filters['is_active']);
            }
            $page = $query->orderBy($filters['sort_by'] ?? 'created_at', $filters['sort_direction'] ?? 'desc')->orderByDesc('id')
                ->paginate($filters['per_page'] ?? 20);
            $data = ['items' => $page->getCollection()->map(fn ($row) => $taxonomy->serialize($row))->all(),
                'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]];
        }

        return response()->json(['success' => true, 'data' => $data]);
    }
}
