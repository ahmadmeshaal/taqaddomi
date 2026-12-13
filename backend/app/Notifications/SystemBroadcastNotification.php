<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class SystemBroadcastNotification extends Notification
{
    public function __construct(private int $broadcastId, private string $title, private string $body) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['event' => 'system_broadcast', 'broadcast_id' => $this->broadcastId,
            'title' => $this->title, 'body' => $this->body];
    }
}
