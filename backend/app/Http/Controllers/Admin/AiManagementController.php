<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AiConfigurationService;
use App\Services\Admin\AiManagementReadService;
use Illuminate\Http\Request;

class AiManagementController extends Controller
{
    public function read(Request $request, AiManagementReadService $service)
    {
        return response()->json(['success' => true, 'data' => $service->read($request, $request->route('operation'),
            $request->route('id') !== null ? (int) $request->route('id') : null, $request->route('feature'))]);
    }

    public function mutate(Request $request, AiConfigurationService $service)
    {
        return response()->json(['success' => true, 'data' => $service->mutate($request, $request->route('feature'))]);
    }
}
