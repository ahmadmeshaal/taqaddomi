<?php

namespace Database\Seeders\Demo;

use App\Models\Admin\Admin;
use App\Models\Admin\AuditLog;
use App\Models\Admin\SystemSetting;
use App\Notifications\SystemBroadcastNotification;
use Illuminate\Support\Facades\DB;

final class Operations
{
    public function populate(Dataset $d): void
    {
        $actor = Admin::superAdmins()->sole();
        // Historical terminal states only: never enqueue a job or leave runnable broadcasts.
        foreach (['completed', 'cancelled', 'failed'] as $index => $status) {
            $body = ['audience' => 'adult_users', 'title' => 'Practice journal update '.($index + 1),
                'body' => 'A fictional historical announcement about reviewing your weekly practice.'];
            $id = DB::table('admin_broadcasts')->insertGetId($body + ['actor_id' => $actor->id,
                'status' => $status, 'audience_count' => $d->publicUsers->count(),
                'idempotency_hash' => hash('sha256', 'historical-demo-'.$index),
                'request_hash' => hash('sha256', json_encode(array_values($body))),
                'completed_at' => $d->ago(7 + $index)] + $d->stamp(8 + $index));
            $recipients = $status === 'completed' ? $d->publicUsers : $d->publicUsers->take(3);
            foreach ($recipients as $recipient => $user) {
                $notification = $d->uuid('broadcast-'.$index, $recipient);
                DB::table('notifications')->insert(['id' => $notification, 'type' => SystemBroadcastNotification::class,
                    'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
                    'data' => json_encode(['broadcast_id' => $id, 'title' => $body['title'], 'body' => $body['body']]),
                    'read_at' => null] + $d->stamp(8 + $index));
                DB::table('admin_broadcast_deliveries')->insert(['broadcast_id' => $id, 'user_id' => $user->id,
                    'notification_id' => $notification, 'status' => 'delivered'] + $d->stamp(8 + $index));
            }
            DB::table('admin_broadcasts')->where('id', $id)->update(['cursor_id' => $recipients->last()->id]);
            AuditLog::forceCreate(['actor_id' => $actor->id, 'action' => 'notifications.broadcast.created',
                'target_type' => 'admin_broadcast', 'target_id' => $id, 'after_data' => ['audience' => 'adult_users'], 'occurred_at' => $d->ago(8 + $index)]);
        }
        // Actual final timezone and history agree. No runtime flag is enabled by this history.
        $setting = SystemSetting::where('key', 'dashboard.timezone')->sole();
        AuditLog::forceCreate(['actor_id' => $actor->id, 'action' => 'settings.updated',
            'target_type' => 'system_setting', 'target_id' => $setting->id,
            'before_data' => ['value' => null], 'after_data' => ['value' => $setting->value, 'revision' => 1], 'occurred_at' => $d->ago(160)]);
        SystemSetting::firstOrCreate(['key' => 'platform_settings.revision'], ['value' => 1]);
    }
}
