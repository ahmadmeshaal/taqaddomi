<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformSettingsController extends Controller
{
    public function read(Request $request, PlatformSettings $settings): JsonResponse
    {
        $operation = $request->route('operation');
        abort_if($operation !== 'history' && $request->query() !== [], 422);
        $data = match ($operation) {
            'index' => $settings->settings(),
            'show' => $settings->settings($request->route('key')),
            'groups' => $settings->groups(),
            'history' => $settings->history($request),
            'status' => $settings->status(),
            'capabilities' => $settings->capabilities(),
        };

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function update(Request $request, PlatformSettings $settings, string $key): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $settings->update($request, $key)]);
    }
}
