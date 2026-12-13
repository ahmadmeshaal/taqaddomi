<?php

namespace App\Services\Admin;

use App\Models\Account\User;
use App\Models\Admin\AuditLog;
use App\Models\Moderation\ModerationAction;
use App\Models\Moderation\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReportModerationDispatcher
{
    public function apply(Request $request, int $id): array
    {
        $data = $request->validate(['action_type' => ['required', Rule::in(['warning', 'temporary_suspension', 'permanent_ban', 'restrict_content'])],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'duration_days' => ['required_if:action_type,temporary_suspension', 'prohibited_unless:action_type,temporary_suspension', 'integer', Rule::in([1, 3, 7, 14, 30])]]);
        abort_if(array_diff(array_keys($request->all()), array_keys($data)), 422);

        return DB::transaction(function () use ($request, $id, $data) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            $reference = Report::findOrFail($id);
            app(ReportAccess::class)->view($actor, $reference);
            $target = app(ReportTargetLocks::class)->lock($reference->reportable_type, $reference->reportable_id);
            $report = Report::query()->lockForUpdate()->findOrFail($id);
            abort_unless($reference->reportable_type === $report->reportable_type && $reference->reportable_id === $report->reportable_id, 409);
            app(ReportAccess::class)->reviewer($actor, $report);
            $input = ['reason' => $data['reason'], 'report_id' => $id];
            $key = $this->key($request);
            $receipt = $key !== null && ($report->reportable_type === 'user'
                ? DB::table('user_moderation_requests')->where(['admin_id' => $actor->id, 'user_id' => $report->reportable_id, 'key_hash' => hash('sha256', $key)])->exists()
                : DB::table('content_moderation_requests')->where(['admin_id' => $actor->id, 'target_type' => $report->reportable_type, 'target_id' => $report->reportable_id, 'key_hash' => hash('sha256', $key)])->exists());
            $created = ! $receipt;
            if ($report->reportable_type === 'user') {
                $operation = match ($data['action_type']) {
                    'warning' => 'warn', 'temporary_suspension' => 'suspend', 'permanent_ban' => 'ban', default => abort(422),
                };
                $result = app(UserModerationService::class)->apply($request, $target, $operation,
                    $input + ['idempotency_key' => $key] + (isset($data['duration_days']) ? ['duration_days' => $data['duration_days']] : []));
                $actionId = $result['data']['moderation_action_id'];
            } else {
                abort_unless(in_array($report->reportable_type, ['tracker', 'entry', 'post', 'comment'], true)
                    && $data['action_type'] === 'restrict_content', 422);
                $existing = app(ModerationContentAccess::class)->actions($report->reportable_type, $report->reportable_id)
                    ->where('action_type', ModerationContentAccess::RESTRICTION)->whereNull('revoked_at')->effectiveAt(now())->first();
                abort_if($existing && (int) $existing->report_id !== $report->id, 409);
                $created = $created && $existing === null;
                $domain = $this->domainRequest($request, $input);
                $result = app(ContentModerationService::class)->apply($domain, $report->reportable_type, $report->reportable_id, 'restrict');
                $actionId = $result['moderation_action_id'];
            }
            // Domain receipts own replay protection; this event is appended only once per case/action.
            if (! AuditLog::where('target_type', 'report')->where('target_id', $id)->where('action', 'report.moderation_action_applied')
                ->where('after_data->moderation_action_id', $actionId)->exists()) {
                app(ReportWorkflowService::class)->record($actor->id, $id, 'moderation_action_applied', [], ['moderation_action_id' => $actionId], $data['reason']);
            }

            return ['moderation_action_id' => $actionId, 'report_status' => $report->status, 'created' => $created];
        }, 3);
    }

    public function reverse(Request $request, int $id): array
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000'], 'report_id' => ['sometimes', 'integer', 'min:1']]);
        abort_if(array_diff(array_keys($request->all()), array_keys($data)), 422);

        return DB::transaction(function () use ($request, $id, $data) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            Gate::forUser($actor)->authorize('moderation.actions.view');
            $action = ModerationAction::findOrFail($id);
            abort_unless(in_array($action->target_type, ['user', 'tracker', 'entry', 'post', 'comment'], true), 409);
            // Existing domain services recheck actor, issuer authority, action state and proofs.
            if ($action->target_type === 'user') {
                abort_if(isset($data['report_id']), 422);
                $operation = match ($action->action_type) {
                    'suspend_account' => 'restore', 'ban_account' => 'unban', default => abort(409),
                };
                Gate::forUser($actor)->authorize($operation === 'unban' ? 'moderation.actions.reverse_permanent' : 'moderation.actions.reverse_temporary');

                $result = app(UserModerationService::class)->apply($request, User::findOrFail($action->target_id), $operation,
                    ['reason' => $data['reason'], 'moderation_action_id' => $id, 'idempotency_key' => $this->key($request)]);
                $result = $result['data'];
            } else {
                $result = app(ContentModerationService::class)->apply($this->domainRequest($request, $data + ['moderation_action_id' => $id]),
                    $action->target_type, $action->target_id, 'restore');
            }
            if ($action->report_id !== null && ! AuditLog::where('target_type', 'report')->where('target_id', $action->report_id)
                ->where('action', 'report.moderation_action_reversed')->where('after_data->moderation_action_id', $id)->exists()) {
                app(ReportWorkflowService::class)->record($actor->id, $action->report_id, 'moderation_action_reversed', [], ['moderation_action_id' => $id], $data['reason']);
            }

            return $result;
        }, 3);
    }

    private function key(Request $request): ?string
    {
        $key = $request->header('Idempotency-Key');
        abort_if($key !== null && ! preg_match('/^[A-Za-z0-9._-]{8,128}$/D', $key), 422);

        return $key;
    }

    private function domainRequest(Request $request, array $input): Request
    {
        $domain = Request::create($request->path(), 'POST', $input);
        $domain->setUserResolver($request->getUserResolver());
        $domain->setLaravelSession($request->session());
        if ($key = $request->header('Idempotency-Key')) {
            $domain->headers->set('Idempotency-Key', $key);
        }

        return $domain;
    }
}
