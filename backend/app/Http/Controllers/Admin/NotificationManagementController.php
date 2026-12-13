<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\BroadcastService;
use App\Services\Admin\NotificationMonitoring;
use Illuminate\Http\Request;

class NotificationManagementController extends Controller
{
    public function read(Request $request, NotificationMonitoring $monitoring, BroadcastService $broadcasts)
    {
        $data = match ($request->route('operation')) {
            'notifications' => $monitoring->notificationList($request),
            'notification_statistics' => $monitoring->notificationStatistics($request),
            'notification' => $monitoring->notificationDetail($request, $request->route('notification')),
            'broadcasts' => $monitoring->broadcastList($request, $broadcasts),
            'broadcast' => $monitoring->broadcastDetail($request, $broadcasts, (int) $request->route('broadcast')),
            'reminders' => $monitoring->reminderList($request),
            'reminder_statistics' => $monitoring->reminderStatistics($request),
        };

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function preview(Request $request, BroadcastService $service)
    {
        return response()->json(['success' => true, 'data' => $service->preview($request)]);
    }

    public function create(Request $request, BroadcastService $service)
    {
        return response()->json(['success' => true, 'data' => $service->create($request)], 202);
    }

    public function cancel(Request $request, BroadcastService $service, int $broadcast)
    {
        abort_if($request->all() !== [], 422);

        return response()->json(['success' => true, 'data' => $service->cancel($request, $broadcast)]);
    }
}
