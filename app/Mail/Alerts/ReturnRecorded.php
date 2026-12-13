<?php

namespace App\Mail\Alerts;

class ReturnRecorded extends AlertMail
{
    public const EVENT = 'return_recorded';

    protected const VIEW = 'emails.alerts.return-recorded';

    public function subjectLine(): string
    {
        return 'Return recorded';
    }
}
