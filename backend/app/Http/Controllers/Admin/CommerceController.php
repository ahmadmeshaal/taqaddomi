<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\CommerceManagementService;
use App\Services\Admin\CommerceReadService;
use Illuminate\Http\Request;

class CommerceController extends Controller
{
    public function read(Request $request, CommerceReadService $service)
    {
        $kind = $request->route('kind');
        $id = $request->route('id') !== null ? (int) $request->route('id') : null;
        $data = match ($request->route('operation')) {
            'index' => $service->listing($request, $kind), 'statistics' => $service->statistics($request, $kind),
            'show' => $service->details($request, $kind, $id), 'history' => $service->history($request, $id), 'user' => $service->user($request, $id),
        };

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function mutate(Request $request, CommerceManagementService $service)
    {
        return response()->json(['success' => true, 'data' => $service->mutate($request, $request->route('kind'),
            $request->route('id') !== null ? (int) $request->route('id') : null, $request->route('operation'))]);
    }
}
