<?php

namespace App\Mail;

use App\Models\AccessRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccessRequested extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public AccessRequest $access)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Live access request {$this->access->number}: {$this->access->client->name}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.access.requested');
    }
}
