<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\TaxonomyManagement;
use App\Services\Admin\TaxonomyQueries;
use Illuminate\Http\Request;

class TaxonomyController extends Controller
{
    public function handle(Request $request, TaxonomyManagement $taxonomy, TaxonomyQueries $queries)
    {
        $taxonomy_id = $request->route('taxonomy_id');
        $kind = $request->route('taxonomy_kind');
        $operation = $request->route('taxonomy_operation');
        if (in_array($operation, ['create', 'update', 'activate', 'deactivate'], true)) {
            return response()->json(['success' => true, 'data' => $taxonomy->mutate($request, $kind, $taxonomy_id, $operation)], $operation === 'create' ? 201 : 200);
        }
        $data = $queries->read($request, $taxonomy);

        return response()->json(['success' => true, 'data' => $data]);
    }
}
