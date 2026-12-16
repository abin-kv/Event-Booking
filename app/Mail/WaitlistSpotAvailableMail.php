<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\WaitlistEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WaitlistSpotAvailableMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly WaitlistEntry $entry,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Seats Available Now: '.$this->entry->event->title,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.waitlist-spot-available',
        );
    }
}
