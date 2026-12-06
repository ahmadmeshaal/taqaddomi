<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class CreatorManagementNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $event, private string $targetType, private int $targetId)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['event' => $this->event, 'target_type' => $this->targetType, 'target_id' => $this->targetId];
    }
}
