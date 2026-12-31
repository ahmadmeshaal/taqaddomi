<?php

namespace App\Events;

use App\Models\Account\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\DB;
use Throwable;

class UserNotificationsChanged implements ShouldBroadcastNow
{
    public function __construct(private int $recipient, private int $version, private ?string $notificationId) {}

    public static function publish(User $user, ?string $notificationId = null): void
    {
        if (config('broadcasting.default') !== 'reverb' || ! config('broadcasting.connections.reverb.key')) {
            return;
        }

        $event = new self($user->id, $user->auth_version, $notificationId);
        DB::afterCommit(static function () use ($event) {
            try {
                event($event);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    public function broadcastAs(): string
    {
        return 'notifications.changed';
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("users.{$this->recipient}.notifications.{$this->version}");
    }

    public function broadcastWith(): array
    {
        return ['id' => $this->notificationId];
    }
}
