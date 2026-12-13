<?php

namespace App\Jobs;

use App\Models\Account\User;
use App\Notifications\SystemBroadcastNotification;
use App\Services\Admin\BroadcastAudience;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProcessAdminBroadcast implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $broadcastId) {}

    public function handle(BroadcastAudience $audience): void
    {
        DB::transaction(function () use ($audience) {
            $broadcast = DB::table('admin_broadcasts')->where('id', $this->broadcastId)->lockForUpdate()->first();
            if (! $broadcast || in_array($broadcast->status, ['cancelled', 'completed', 'failed'], true)) {
                return;
            }
            $ids = $audience->query($broadcast->audience)->where('users.id', '>', $broadcast->cursor_id)
                ->orderBy('users.id')->limit(100)->pluck('users.id');
            if ($ids->isEmpty()) {
                DB::table('admin_broadcasts')->where('id', $broadcast->id)->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()]);

                return;
            }
            foreach ($ids as $id) {
                $user = User::query()->with(['settings', 'creatorProfile'])->lockForUpdate()->find($id);
                if (! $user) {
                    continue;
                }
                if (DB::table('admin_broadcast_deliveries')->where('broadcast_id', $broadcast->id)->where('user_id', $id)->exists()) {
                    continue;
                }
                if (! $audience->permits($user, $broadcast->audience)) {
                    DB::table('admin_broadcast_deliveries')->insert(['broadcast_id' => $broadcast->id, 'user_id' => $id,
                        'status' => 'skipped', 'created_at' => now(), 'updated_at' => now()]);

                    continue;
                }
                $notification = new SystemBroadcastNotification($broadcast->id, $broadcast->title, $broadcast->body);
                $notificationId = (string) Str::uuid();
                DB::table('notifications')->insert(['id' => $notificationId, 'type' => $notification::class,
                    'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id,
                    'data' => json_encode($notification->toDatabase($user), JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now()]);
                DB::table('admin_broadcast_deliveries')->insert(['broadcast_id' => $broadcast->id, 'user_id' => $id,
                    'notification_id' => $notificationId, 'status' => 'delivered', 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('admin_broadcasts')->where('id', $broadcast->id)->update(['cursor_id' => $ids->last(), 'status' => 'processing', 'updated_at' => now()]);
            self::dispatch($broadcast->id)->afterCommit();
        }, 3);
    }

    public function failed(\Throwable $exception): void
    {
        DB::table('admin_broadcasts')->where('id', $this->broadcastId)->whereIn('status', ['pending', 'processing'])
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
