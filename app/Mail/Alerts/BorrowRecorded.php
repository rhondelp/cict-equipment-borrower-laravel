<?php

namespace App\Mail\Alerts;

class BorrowRecorded extends AlertMail
{
    public const EVENT = 'borrow_recorded';

    protected const VIEW = 'emails.alerts.borrow-recorded';

    public function subjectLine(): string
    {
        return $this->data['issued_only'] ? 'Items issued to you' : 'Borrow recorded';
    }
}
