<?php

namespace App\Mail\Alerts;

class RequestApproved extends AlertMail
{
    public const EVENT = 'request_approved';

    protected const VIEW = 'emails.alerts.request-approved';

    public function subjectLine(): string
    {
        return 'Your request was approved';
    }
}
