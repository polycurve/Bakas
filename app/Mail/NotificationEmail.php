<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Queued mirror of an in-app notification (Batch E-2). Sent only when
 * bakas.notifications.email_enabled is on (default off). Mirrors the in-app
 * title/detail/url exactly, so it never carries grade values or student
 * identity details.
 */
class NotificationEmail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $title,
        public string $detail,
        public string $url,
        public string $occurredAtUtc,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->title,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'notifications.email',
        );
    }
}
