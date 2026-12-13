<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class SubscriptionManagementNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $event, private int $subscriptionId)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['event' => $this->event, 'subscription_id' => $this->subscriptionId, 'is_demo' => true];
    }
}
