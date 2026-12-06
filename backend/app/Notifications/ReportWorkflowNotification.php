<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class ReportWorkflowNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private int $reportId, private string $event)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['report_id' => $this->reportId, 'event' => $this->event];
    }
}
