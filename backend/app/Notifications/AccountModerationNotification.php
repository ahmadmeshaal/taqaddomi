<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class AccountModerationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $event, private int $actionId, private ?string $endsAt)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->event;
    }

    public function toDatabase(object $notifiable): array
    {
        return ['event' => $this->event, 'moderation_action_id' => $this->actionId, 'restriction_ends_at' => $this->endsAt];
    }
}
