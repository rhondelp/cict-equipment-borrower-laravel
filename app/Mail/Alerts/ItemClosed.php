<?php

namespace App\Mail\Alerts;

class ItemClosed extends AlertMail
{
    public const EVENT = 'item_closed';

    protected const VIEW = 'emails.alerts.item-closed';

    public function subjectLine(): string
    {
        return 'Closed at zero balance: '.$this->data['name'];
    }
}
