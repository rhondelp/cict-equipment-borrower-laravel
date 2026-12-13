<?php

namespace App\Mail\Alerts;

use Illuminate\Mail\Mailables\Content;

// The daily notifications:return reminder. Same view and title/body as ReturnNotification, which the
// manual "Email" button still sends directly so the admin sees the result at once.
class ReturnReminder extends AlertMail
{
    public const EVENT = 'overdue';

    protected const VIEW = 'emails.return-notification';

    public function subjectLine(): string
    {
        return 'Return Notice';
    }

    public function content(): Content
    {
        return new Content(markdown: static::VIEW, with: ['details' => $this->data]);
    }
}
