<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\SecurityMonitoring;
use Illuminate\Http\Request;

class SecurityMonitoringController extends Controller
{
    public function read(Request $request, SecurityMonitoring $service)
    {
        $data = match ($request->route('operation')) {
            'audit_list' => $service->auditList($request),
            'audit_statistics' => $service->auditStatistics($request),
            'audit_detail' => $service->auditDetail($request, (int) $request->route('auditLog')),
            'event_list' => $service->eventList($request),
            'event_statistics' => $service->eventStatistics($request),
            'event_detail' => $service->eventDetail($request, (int) $request->route('event')),
            'overview' => $service->overview($request),
            'settings' => $service->settings($request),
        };

        return response()->json(['success' => true, 'data' => $data]);
    }
}
