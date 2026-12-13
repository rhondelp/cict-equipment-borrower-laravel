<?php

namespace App\Mail\Alerts;

class LowBalance extends AlertMail
{
    public const EVENT = 'low_balance';

    protected const VIEW = 'emails.alerts.low-balance';

    public function subjectLine(): string
    {
        return 'Low balance: '.$this->data['name'].' ('.$this->data['available'].' '.$this->data['unit'].' left)';
    }
}
