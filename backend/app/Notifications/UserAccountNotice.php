<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserAccountNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $event)
    {
        $this->onConnection('database');
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['event' => $this->event];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Taqaddomi account update')->line('An account security action was completed: '.$this->event)
            ->line('If you did not request this change, use account recovery or contact support.');
    }
}
