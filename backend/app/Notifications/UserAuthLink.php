<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserAuthLink extends Notification
{
    public function __construct(public string $purpose, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $verify = $this->purpose === 'verify';

        return (new MailMessage)->subject($verify ? 'Verify your Taqaddomi email' : 'Reset your Taqaddomi password')
            ->line($verify ? 'Confirm your email address. This link expires in 24 hours.' : 'This password reset link expires in 60 minutes.')
            ->action($verify ? 'Verify email' : 'Reset password', $this->url)
            ->line('If you did not request this, you can ignore this message.');
    }
}
