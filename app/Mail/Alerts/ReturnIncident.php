<?php

namespace App\Mail\Alerts;

class ReturnIncident extends AlertMail
{
    public const EVENT = 'return_incident';

    protected const VIEW = 'emails.alerts.return-incident';

    public function subjectLine(): string
    {
        return 'Damaged or lost on return: '.$this->data['borrower'];
    }
}
