<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class AdminInvitationMail extends Mailable
{
    public function __construct(public readonly string $enrollmentUrl) {}

    public function build(): self
    {
        return $this->subject('Taqaddomi administrator enrollment')
            ->text('mail.admin-invitation')
            ->with(['enrollmentUrl' => $this->enrollmentUrl]);
    }
}
