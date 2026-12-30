<?php

namespace App\Mail;

use App\Models\AccessRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccessDecided extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public AccessRequest $access)
    {
    }

    public function envelope(): Envelope
    {
        // A decided request is rejected or approved for good; later states (in session, closed,
        // revoked, expired) all follow an approval, as on the request page.
        $decision = $this->access->status === 'rejected'
            ? "Rejected: live access {$this->access->number}"
            : "Approved: live access {$this->access->number} ({$this->access->approved_minutes} min)";

        return new Envelope(subject: "{$decision} for {$this->access->client->name}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.access.decided');
    }
}
