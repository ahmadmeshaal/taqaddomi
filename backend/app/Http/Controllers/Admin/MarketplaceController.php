<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\MarketplaceManagementService;
use App\Services\Admin\MarketplaceReadService;
use Illuminate\Http\Request;

class MarketplaceController extends Controller
{
    public function read(Request $request, MarketplaceReadService $service)
    {
        $kind = $request->route('kind');
        $id = $request->route('id') !== null ? (int) $request->route('id') : null;
        $data = match ($request->route('operation')) {
            'index' => $service->listing($request, $kind), 'statistics' => $service->statistics($request, $kind),
            'show' => $service->details($request, $kind, $id), 'chapters' => $service->chapters($request, $id),
            'versions' => $service->versions($request, $id), 'history' => $service->history($request, $kind, $id),
        };

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function mutate(Request $request, int $id, MarketplaceManagementService $service)
    {
        return response()->json(['success' => true, 'data' => $service->mutate($request, $request->route('kind'), $id, $request->route('operation'))]);
    }
}
