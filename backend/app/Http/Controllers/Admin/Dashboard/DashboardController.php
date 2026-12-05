<?php

namespace App\Http\Controllers\Admin\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Dashboard\DashboardAnalyticsRequest;
use App\Services\Admin\AdminAuthorizationService;
use App\Services\Admin\Dashboard\DashboardAnalytics;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function show(DashboardAnalyticsRequest $request, DashboardAnalytics $dashboard, AdminAuthorizationService $authorization): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Dashboard statistics retrieved successfully.',
            'data' => $dashboard->report(
                $request->route('module'), $request->validated(), $authorization->permissionsFor($request->user('admin')),
            ),
        ]);
    }
}
