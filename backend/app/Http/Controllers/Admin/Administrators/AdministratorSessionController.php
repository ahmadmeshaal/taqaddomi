<?php

namespace App\Http\Controllers\Admin\Administrators;

use App\Http\Controllers\Controller;
use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Security\SecurityEvent;
use App\Services\Admin\AdminSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdministratorSessionController extends Controller
{
    public function index(Request $request, string $admin, AdminSessionService $sessions): JsonResponse
    {
        $target = Admin::query()->findOrFail($admin);
        Gate::forUser($request->user('admin'))->authorize('viewSessions', $target);
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        return response()->json(['success' => true, 'data' => $sessions->listFor($target, $data['per_page'] ?? 20, $data['page'] ?? 1)]);
    }

    public function destroy(Request $request, string $admin, string $session_ref, AdminSessionService $sessions): JsonResponse
    {
        $target = Admin::query()->findOrFail($admin);
        Gate::forUser($request->user('admin'))->authorize('revokeSession', $target);
        $sessions->revokeFor($request, $target, $session_ref);

        return response()->json(['success' => true, 'message' => 'Administrator session revoked successfully.', 'data' => ['revoked_sessions_count' => 1]]);
    }

    public function revokeAll(Request $request, string $admin, AdminSessionService $sessions): JsonResponse
    {
        $target = Admin::query()->findOrFail($admin);
        Gate::forUser($request->user('admin'))->authorize('revokeSession', $target);
        $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $count = $sessions->revokeAllFor($request, $target);

        return response()->json(['success' => true, 'message' => 'Administrator sessions revoked successfully.',
            'data' => ['revoked_sessions_count' => $count]]);
    }

    public function activity(Request $request, string $admin): JsonResponse
    {
        $target = Admin::query()->findOrFail($admin);
        Gate::forUser($request->user('admin'))->authorize('viewActivityHistory', $target);
        $data = $request->validate([
            'event_type' => ['sometimes', 'string', 'max:100'], 'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'], 'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $audit = AuditLog::query()->where('target_type', 'admin')->where('target_id', $target->id)
            ->when(isset($data['event_type']), fn ($q) => $q->where('action', $data['event_type']))
            ->when(isset($data['from']), fn ($q) => $q->whereDate('occurred_at', '>=', $data['from']))
            ->when(isset($data['to']), fn ($q) => $q->whereDate('occurred_at', '<=', $data['to']))
            ->orderByDesc('occurred_at')->orderByDesc('id')->paginate($data['per_page'] ?? 20);
        $events = SecurityEvent::query()->where('admin_id', $target->id)
            ->when(isset($data['event_type']), fn ($q) => $q->where('event_type', $data['event_type']))
            ->when(isset($data['from']), fn ($q) => $q->whereDate('occurred_at', '>=', $data['from']))
            ->when(isset($data['to']), fn ($q) => $q->whereDate('occurred_at', '<=', $data['to']))
            ->orderByDesc('occurred_at')->orderByDesc('id')->paginate($data['per_page'] ?? 20);

        return response()->json(['success' => true, 'data' => [
            'audit' => ['items' => $audit->getCollection()->map(fn (AuditLog $row) => [
                'id' => $row->id, 'action' => $row->action, 'occurred_at' => $row->occurred_at?->toIso8601String(),
                'target_type' => $row->target_type, 'target_id' => $row->target_id,
            ])->all(), 'total' => $audit->total()],
            'security_events' => ['items' => $events->getCollection()->map(fn (SecurityEvent $row) => [
                'id' => $row->id, 'event_type' => $row->event_type, 'occurred_at' => $row->occurred_at?->toIso8601String(),
            ])->all(), 'total' => $events->total()],
            'pagination' => ['current_page' => $audit->currentPage(), 'per_page' => $audit->perPage()],
        ]]);
    }
}
