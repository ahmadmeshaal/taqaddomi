<?php

namespace App\Services\Admin;

use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\Report;
use App\Notifications\ReportWorkflowNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReportWorkflowService
{
    public function apply(Request $request, int $id, string $operation): array
    {
        $rules = ['reason' => [$operation === 'claim' ? 'sometimes' : 'required', 'string', 'min:10', 'max:1000']];
        if ($operation === 'resolve') {
            $rules = ['resolution_notes' => ['required', 'string', 'min:10', 'max:1000']];
        }
        if ($operation === 'assign') {
            $rules['admin_id'] = ['required', 'integer', 'min:1'];
        }
        if ($operation === 'priority') {
            $rules['priority'] = ['required', Rule::in(['low', 'normal', 'high', 'urgent'])];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), array_keys($rules)), 422);
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[A-Za-z0-9._-]{8,128}$/D', $key), 422);

        return DB::transaction(function () use ($request, $id, $operation, $data, $key) {
            $reason = $data['resolution_notes'] ?? $data['reason'] ?? null;
            $sessions = app(AdminSessionService::class);
            $actor = $sessions->lockCurrentActor($request);
            Gate::forUser($actor)->authorize(match ($operation) {
                'resolve' => 'reports.resolve', 'dismiss' => 'reports.dismiss', default => 'reports.review',
            });
            abort_if(in_array($operation, ['assign', 'reopen'], true) && ! $actor->isSuperAdmin(), 403);
            $reviewer = $operation === 'assign' ? Admin::query()->lockForUpdate()->findOrFail($data['admin_id']) : $actor;
            $report = Report::query()->lockForUpdate()->findOrFail($id);
            $access = app(ReportAccess::class);
            // A conflicting claim is a lifecycle conflict, rather than a disclosure of case data.
            if ($operation !== 'claim') {
                $access->view($actor, $report);
            }
            abort_unless($access->eligible($actor, $report->reportable_type), 403);
            abort_if($report->escalated_at && ! $actor->isSuperAdmin(), 403);
            if ($operation === 'assign') {
                abort_unless($access->eligible($reviewer, $report->reportable_type)
                    && (! $report->escalated_at || $reviewer->isSuperAdmin()), 422);
            }
            if (in_array($operation, ['resolve', 'dismiss', 'escalate'], true)) {
                // Receipt replay still requires current ownership, including after closure.
                abort_unless((int) $report->assigned_to_admin_id === $actor->id, 409);
            }
            if (in_array($operation, ['release', 'priority'], true)) {
                abort_unless($actor->isSuperAdmin() || (int) $report->assigned_to_admin_id === $actor->id, 403);
            }
            if ($operation === 'reopen') {
                $sessions->consumeReauthentication($request);
            }
            $scope = ['admin_id' => $actor->id, 'target_type' => 'report', 'target_id' => $id, 'key_hash' => hash('sha256', $key ?? '')];
            $canonical = $data;
            ksort($canonical);
            $hash = hash('sha256', json_encode([$operation, $canonical], JSON_THROW_ON_ERROR));
            if ($key !== null && $receipt = DB::table('content_moderation_requests')->where($scope)->first()) {
                abort_unless(hash_equals($receipt->request_hash, $hash), 409);

                return json_decode($receipt->response, true, flags: JSON_THROW_ON_ERROR);
            }
            $before = $access->summary($report);
            if ($operation === 'reopen') {
                abort_unless(in_array($report->status, ['resolved', 'dismissed'], true), 409);
                $report->forceFill(['status' => 'pending', 'resolved_at' => null, 'assigned_to_admin_id' => null,
                    'assigned_by_admin_id' => null, 'assigned_at' => null]);
            } else {
                abort_unless(in_array($report->status, ['pending', 'under_review'], true) && $report->resolved_at === null, 409);
                switch ($operation) {
                    case 'claim':
                    case 'assign':
                        abort_if($operation === 'claim' && $report->assigned_to_admin_id !== null
                            && (int) $report->assigned_to_admin_id !== $actor->id, 409);
                        if ((int) $report->assigned_to_admin_id !== $reviewer->id || $report->status !== 'under_review') {
                            $report->forceFill(['assigned_to_admin_id' => $reviewer->id, 'assigned_by_admin_id' => $actor->id,
                                'assigned_at' => now(), 'status' => 'under_review']);
                        }
                        break;
                    case 'release':
                        abort_unless($report->status === 'under_review' && $report->assigned_to_admin_id !== null, 409);
                        $report->forceFill(['assigned_to_admin_id' => null, 'assigned_by_admin_id' => null, 'assigned_at' => null, 'status' => 'pending']);
                        break;
                    case 'priority':
                        $report->forceFill(['priority' => $data['priority']]);
                        break;
                    case 'escalate':
                        $access->reviewer($actor, $report);
                        if ($report->escalated_at === null) {
                            $report->forceFill(['escalated_at' => now(), 'escalated_by_admin_id' => $actor->id,
                                'escalation_reason' => $reason, 'assigned_to_admin_id' => null,
                                'assigned_by_admin_id' => null, 'assigned_at' => null, 'status' => 'pending']);
                        }
                        break;
                    case 'resolve':
                    case 'dismiss':
                        $access->reviewer($actor, $report);
                        abort_if($operation === 'dismiss' && $report->moderationActions()->whereNull('revoked_at')->effectiveAt(now())->exists(), 409);
                        $report->forceFill(['status' => $operation === 'resolve' ? 'resolved' : 'dismissed',
                            'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'resolved_at' => now(), 'resolution_notes' => $reason]);
                        break;
                    default:
                        abort(404);
                }
            }
            if ($report->isDirty()) {
                $report->save();
                $after = $access->summary($report);
                if (in_array($operation, ['resolve', 'dismiss'], true)) {
                    $after['resolution_seconds'] = max(0, (int) $report->created_at->diffInSeconds(now()));
                }
                $this->record($actor->id, $id, $operation, $before, $after, $reason);
                if (in_array($operation, ['claim', 'assign'], true)) {
                    $reviewer->notify(new ReportWorkflowNotification($id, 'assigned'));
                }
                if ($operation === 'escalate') {
                    Admin::query()->where('role', 'super_admin')->where('is_active', true)->get()
                        ->filter(fn ($admin) => $access->eligible($admin, $report->reportable_type))
                        ->each(fn ($admin) => $admin->notify(new ReportWorkflowNotification($id, 'escalated')));
                }
                if (in_array($operation, ['resolve', 'dismiss'], true)) {
                    $report->reporter?->notify(new ReportWorkflowNotification($id, $report->status));
                }
            }
            $response = $access->summary($report);
            if ($key !== null) {
                DB::table('content_moderation_requests')->insert($scope + ['request_hash' => $hash,
                    'response' => json_encode($response, JSON_THROW_ON_ERROR)]);
            }

            return $response;
        }, 3);
    }

    public function record(int $actor, int $report, string $event, array $before, array $after, ?string $reason = null): void
    {
        AuditLog::forceCreate(['actor_id' => $actor, 'target_type' => 'report', 'target_id' => $report,
            'action' => 'report.'.$event, 'before_data' => $before, 'after_data' => $after,
            'reason' => $reason, 'request_id' => (string) Str::uuid(), 'occurred_at' => now()]);
    }
}
