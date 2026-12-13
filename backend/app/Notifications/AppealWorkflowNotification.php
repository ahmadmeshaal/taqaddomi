<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class AppealWorkflowNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private int $appealId, private string $event)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['appeal_id' => $this->appealId, 'event' => $this->event];
    }
}
