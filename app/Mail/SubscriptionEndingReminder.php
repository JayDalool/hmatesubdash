<?php

namespace App\Mail;

use App\Models\ClientProductSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionEndingReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public ClientProductSubscription $subscription,
        public int $daysLeft,
    ) {
    }

    public function envelope(): Envelope
    {
        $product = $this->subscription->product?->name ?? 'subscription';

        return new Envelope(
            subject: $this->daysLeft === 0
                ? "Your {$product} subscription ends today"
                : "Your {$product} subscription ends in {$this->daysLeft} day" . ($this->daysLeft === 1 ? '' : 's'),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.subscription.ending');
    }
}
