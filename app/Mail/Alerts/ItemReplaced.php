<?php

namespace App\Mail\Alerts;

class ItemReplaced extends AlertMail
{
    public const EVENT = 'item_replaced';

    protected const VIEW = 'emails.alerts.item-replaced';

    public function subjectLine(): string
    {
        return 'Item replaced: '.$this->data['old'].' → '.$this->data['new'];
    }
}
