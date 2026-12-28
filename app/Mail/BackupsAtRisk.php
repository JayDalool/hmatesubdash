<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class BackupsAtRisk extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Collection $targets)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Backups needing attention: {$this->targets->count()}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.backups.at-risk');
    }
}
