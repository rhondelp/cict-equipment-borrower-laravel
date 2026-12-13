<?php

namespace App\Mail\Alerts;

class RequestDeclined extends AlertMail
{
    public const EVENT = 'request_declined';

    protected const VIEW = 'emails.alerts.request-declined';

    public function subjectLine(): string
    {
        return 'Your request was declined';
    }
}
