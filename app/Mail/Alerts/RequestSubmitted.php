<?php

namespace App\Mail\Alerts;

class RequestSubmitted extends AlertMail
{
    public const EVENT = 'request_submitted';

    protected const VIEW = 'emails.alerts.request-submitted';

    public function subjectLine(): string
    {
        $count = count($this->data['lines']);

        return 'New request from '.$this->data['borrower'].($count > 1 ? ' ('.$count.' items)' : '');
    }
}
