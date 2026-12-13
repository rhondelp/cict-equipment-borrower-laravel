<?php

namespace App\Mail\Alerts;

use App\Support\Alerts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

// One automatic email. Built from plain data at the moment of the event, sent only through
// Alerts::send(), queued, and released after the action's transaction commits.
abstract class AlertMail extends Mailable implements ShouldQueue
{
    use Queueable;

    // The config('office.alerts.enabled') key.
    public const EVENT = '';

    // The markdown view under resources/views/emails/alerts.
    protected const VIEW = '';

    public function __construct(public array $data)
    {
        $this->afterCommit();
    }

    abstract public function subjectLine(): string;

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        return new Content(markdown: static::VIEW, with: $this->data);
    }

    // On a real queue a failure is rethrown so the worker can retry it, and failed() logs it once
    // when the tries run out. On the sync queue the send runs inside the request, so it is logged
    // and swallowed here: a mail problem must never turn a finished action into an error page.
    public function send($mailer)
    {
        try {
            $sent = parent::send($mailer);
        } catch (\Throwable $e) {
            if (! $this->runsInline()) {
                throw $e;
            }
            $this->failed($e);

            return null;
        }

        Alerts::log('email_sent', $this);

        return $sent;
    }

    public function failed(\Throwable $e): void
    {
        Alerts::log('email_failed', $this, $e);
    }

    public function recipientList(): string
    {
        return collect($this->to)->pluck('address')->implode(', ');
    }

    private function runsInline(): bool
    {
        $connection = $this->connection ?? config('queue.default');

        return config("queue.connections.{$connection}.driver") === 'sync';
    }
}
