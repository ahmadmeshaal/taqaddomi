<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Tracking\Reminder;
use App\Notifications\AccountModerationNotification;
use App\Notifications\AppealWorkflowNotification;
use App\Notifications\CreatorManagementNotification;
use App\Notifications\MarketplaceNotification;
use App\Notifications\ReportWorkflowNotification;
use App\Notifications\SubscriptionManagementNotification;
use App\Notifications\SystemBroadcastNotification;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class NotificationMonitoring
{
    private function page($query, Request $request, callable $project): array
    {
        $page = $query->orderByDesc('id')->paginate((int) $request->input('per_page', 20));

        return ['items' => $page->getCollection()->map($project)->values()->all(),
            'pagination' => ['total' => $page->total(), 'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]];
    }

    private function filters(Request $request, array $extra = []): array
    {
        $rules = ['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from']] + $extra;
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);

        return $data;
    }

    private function dates($query, array $data): void
    {
        if (isset($data['from'])) {
            $query->where('created_at', '>=', $data['from'].' 00:00:00');
        }
        if (isset($data['to'])) {
            $query->where('created_at', '<', CarbonImmutable::parse($data['to'])->addDay()->toDateString().' 00:00:00');
        }
    }

    private function notifications(Request $request)
    {
        Gate::forUser($request->user('admin'))->authorize('notifications.view');
        $data = $this->filters($request, ['type' => ['sometimes', 'string', 'max:120'], 'read' => ['sometimes', Rule::in(['read', 'unread'])],
            'recipient_id' => ['sometimes', 'integer', 'min:1']]);
        $query = DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass());
        $this->dates($query, $data);
        if (isset($data['type'])) {
            $query->where('type', $data['type']);
        }
        if (isset($data['read'])) {
            $query->{$data['read'] === 'read' ? 'whereNotNull' : 'whereNull'}('read_at');
        }
        if (isset($data['recipient_id'])) {
            $query->where('notifiable_id', $data['recipient_id']);
        }

        return $query;
    }

    private function notificationType(string $type): string
    {
        $known = [SystemBroadcastNotification::class => 'system_broadcast',
            AccountModerationNotification::class => 'account_moderation',
            AppealWorkflowNotification::class => 'appeal_workflow',
            CreatorManagementNotification::class => 'creator_management',
            MarketplaceNotification::class => 'marketplace',
            ReportWorkflowNotification::class => 'report_workflow',
            SubscriptionManagementNotification::class => 'subscription_management'];

        return $known[$type] ?? 'other';
    }

    private function notification($row): array
    {
        return ['id' => $row->id, 'type' => $this->notificationType($row->type), 'recipient_id' => (int) $row->notifiable_id,
            'created_at' => $row->created_at, 'read_at' => $row->read_at];
    }

    public function notificationList(Request $request): array
    {
        return $this->page($this->notifications($request)->select('id', 'type', 'notifiable_id', 'created_at', 'read_at'), $request, $this->notification(...));
    }

    public function notificationStatistics(Request $request): array
    {
        $query = $this->notifications($request);
        $read = (clone $query)->whereNotNull('read_at')->count();
        $total = (clone $query)->count();
        $types = (clone $query)->selectRaw('type, COUNT(*) as total')->groupBy('type')->get();
        $broadcasts = (clone $query)->where('type', SystemBroadcastNotification::class)->count();

        return ['retained_records' => $total, 'read_records' => $read, 'unread_records' => $total - $read,
            'broadcast_records' => $broadcasts, 'created_today' => (clone $query)->where('created_at', '>=', today())->count(),
            'types' => $types->map(fn ($row) => ['type' => $this->notificationType($row->type), 'count' => (int) $row->total])->all()];
    }

    public function notificationDetail(Request $request, string $id): array
    {
        abort_if($request->query() !== [], 422);
        Gate::forUser($request->user('admin'))->authorize('notifications.view');
        $row = DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())
            ->select('id', 'type', 'notifiable_id', 'created_at', 'read_at')->find($id);
        abort_unless($row, 404);

        return $this->notification($row);
    }

    public function broadcastList(Request $request, BroadcastService $service): array
    {
        Gate::forUser($request->user('admin'))->authorize('notifications.view');
        $data = $this->filters($request, ['status' => ['sometimes', Rule::in(['pending', 'processing', 'completed', 'cancelled', 'failed'])]]);
        $query = DB::table('admin_broadcasts');
        $this->dates($query, $data);
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        return $this->page($query->select('id'), $request, fn ($row) => $service->status($row->id));
    }

    public function broadcastDetail(Request $request, BroadcastService $service, int $id): array
    {
        abort_if($request->query() !== [], 422);
        Gate::forUser($request->user('admin'))->authorize('notifications.view');

        return $service->status($id);
    }

    private function reminders(Request $request)
    {
        Gate::forUser($request->user('admin'))->authorize('notifications.view');
        $data = $this->filters($request, ['active' => ['sometimes', Rule::in(['true', 'false'])],
            'user_id' => ['sometimes', 'integer', 'min:1']]);
        $query = Reminder::query();
        $this->dates($query, $data);
        if (isset($data['active'])) {
            $query->where('is_active', $data['active'] === 'true');
        }
        if (isset($data['user_id'])) {
            $query->where('user_id', $data['user_id']);
        }

        return $query;
    }

    private function reminder(Reminder $row): array
    {
        return ['id' => $row->id, 'user_id' => $row->user_id, 'is_active' => $row->is_active,
            'schedule_type' => $this->scheduleType($row),
            'due' => $row->is_active && $row->next_run_at !== null && $row->next_run_at->lte(now()),
            'next_run_at' => $row->next_run_at?->toIso8601String(), 'last_sent_at' => $row->last_sent_at?->toIso8601String(),
            'created_at' => $row->created_at?->toIso8601String()];
    }

    private function scheduleType(Reminder $row): string
    {
        $type = $row->schedule['type'] ?? null;

        return in_array($type, ['daily', 'weekly', 'monthly', 'custom'], true) ? $type : 'other';
    }

    public function reminderList(Request $request): array
    {
        return $this->page($this->reminders($request)->select('id', 'user_id', 'is_active', 'schedule', 'next_run_at', 'last_sent_at', 'created_at'),
            $request, $this->reminder(...));
    }

    public function reminderStatistics(Request $request): array
    {
        $query = $this->reminders($request);
        $total = (clone $query)->count();
        $active = (clone $query)->where('is_active', true)->count();
        $due = (clone $query)->where('is_active', true)->whereNotNull('next_run_at')->where('next_run_at', '<=', now())->count();
        $upcoming = (clone $query)->where('is_active', true)->where('next_run_at', '>', now())->count();
        $sent = (clone $query)->whereNotNull('last_sent_at')->count();
        $types = [];
        (clone $query)->select('id', 'schedule')->chunkById(200, function ($rows) use (&$types) {
            foreach ($rows as $row) {
                $type = $this->scheduleType($row);
                $types[$type] = ($types[$type] ?? 0) + 1;
            }
        });

        return ['total' => $total, 'active' => $active, 'inactive' => $total - $active, 'due' => $due,
            'upcoming' => $upcoming, 'recorded_sent' => $sent, 'schedule_types' => $types];
    }
}
