<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class MarketplaceNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $event, private string $kind, private int $targetId)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['event' => $this->event, 'target_type' => $this->kind, 'target_id' => $this->targetId];
    }
}
