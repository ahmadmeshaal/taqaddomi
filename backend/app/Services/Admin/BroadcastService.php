<?php

namespace App\Services\Admin;

use App\Jobs\ProcessAdminBroadcast;
use App\Models\Admin\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BroadcastService
{
    private function input(Request $request, bool $creation): array
    {
        $rules = ['audience' => ['required', Rule::in(BroadcastAudience::TYPES)], 'title' => ['required', 'string', 'min:3', 'max:120'],
            'body' => ['required', 'string', 'min:10', 'max:1000']];
        if ($creation) {
            $rules['confirm'] = ['required', 'accepted'];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), array_keys($rules)), 422);
        foreach (['title', 'body'] as $field) {
            abort_if(trim($data[$field]) !== $data[$field] || preg_match('/[<>]|(?:https?:\/\/|www\.|javascript:|data:)|[\x00-\x08\x0B\x0C\x0E-\x1F]/iu', $data[$field]), 422);
        }

        return $data;
    }

    public function preview(Request $request): array
    {
        Gate::forUser($request->user('admin'))->authorize('notifications.broadcast');
        $data = $this->input($request, false);

        return ['audience' => $data['audience'], 'eligible_recipients' => app(BroadcastAudience::class)->count($data['audience']),
            'membership' => 'evaluated_at_delivery'];
    }

    public function create(Request $request): array
    {
        $data = $this->input($request, true);
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match('/^[A-Za-z0-9._-]{8,128}$/D', $key), 422);
        $hash = hash('sha256', json_encode([$data['audience'], $data['title'], $data['body']], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $data, $key, $hash) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            Gate::forUser($actor)->authorize('notifications.broadcast');
            abort_unless($actor->hasTwoFactorEnabled(), 403);
            app(AdminSessionService::class)->consumeReauthentication($request);
            $keyHash = hash('sha256', $key);
            $prior = DB::table('admin_broadcasts')->where('actor_id', $actor->id)->where('idempotency_hash', $keyHash)->first();
            if ($prior) {
                abort_unless(hash_equals($prior->request_hash, $hash), 409);

                return $this->status($prior->id);
            }
            $count = app(BroadcastAudience::class)->count($data['audience']);
            abort_if($count === 0, 422);
            $id = DB::table('admin_broadcasts')->insertGetId(['actor_id' => $actor->id, 'audience' => $data['audience'],
                'title' => $data['title'], 'body' => $data['body'], 'status' => 'pending', 'audience_count' => $count,
                'idempotency_hash' => $keyHash, 'request_hash' => $hash, 'created_at' => now(), 'updated_at' => now()]);
            AuditLog::forceCreate(['actor_id' => $actor->id, 'target_type' => 'admin_broadcast', 'target_id' => $id,
                'action' => 'notifications.broadcast.created', 'before_data' => null,
                'after_data' => ['audience' => $data['audience'], 'audience_count' => $count],
                'reason' => 'Confirmed system broadcast', 'request_id' => (string) Str::uuid(), 'occurred_at' => now()]);
            ProcessAdminBroadcast::dispatch($id)->afterCommit();

            return $this->status($id);
        }, 3);
    }

    public function cancel(Request $request, int $id): array
    {
        return DB::transaction(function () use ($request, $id) {
            $actor = app(AdminSessionService::class)->lockCurrentActor($request);
            Gate::forUser($actor)->authorize('notifications.manage');
            abort_unless($actor->hasTwoFactorEnabled(), 403);
            $row = DB::table('admin_broadcasts')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            app(AdminSessionService::class)->consumeReauthentication($request);
            abort_unless(in_array($row->status, ['pending', 'processing'], true), 409);
            DB::table('admin_broadcasts')->where('id', $id)->update(['status' => 'cancelled', 'completed_at' => now(), 'updated_at' => now()]);
            AuditLog::forceCreate(['actor_id' => $actor->id, 'target_type' => 'admin_broadcast', 'target_id' => $id,
                'action' => 'notifications.broadcast.cancelled', 'before_data' => ['status' => $row->status],
                'after_data' => ['status' => 'cancelled'], 'reason' => 'Cancel pending system broadcast',
                'request_id' => (string) Str::uuid(), 'occurred_at' => now()]);

            return $this->status($id);
        }, 3);
    }

    public function status(int $id): array
    {
        $row = DB::table('admin_broadcasts')->find($id);
        abort_unless($row, 404);
        $counts = DB::table('admin_broadcast_deliveries')->where('broadcast_id', $id)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return ['id' => $row->id, 'audience' => $row->audience, 'status' => $row->status,
            'preview_count_at_creation' => $row->audience_count, 'delivered' => (int) ($counts['delivered'] ?? 0),
            'skipped' => (int) ($counts['skipped'] ?? 0), 'failed' => (int) ($counts['failed'] ?? 0),
            'processed' => (int) $counts->sum(),
            'created_at' => $row->created_at, 'completed_at' => $row->completed_at];
    }
}
