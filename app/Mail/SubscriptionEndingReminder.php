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
        public bool $forCustomer = false,
    ) {
    }

    public function envelope(): Envelope
    {
        $product = $this->subscription->product?->name ?? 'subscription';
        $when = $this->daysLeft === 0 ? 'today' : "in {$this->daysLeft} day" . ($this->daysLeft === 1 ? '' : 's');

        return new Envelope(
            subject: $this->forCustomer
                ? "Your {$product} subscription ends {$when}"
                : "{$this->subscription->client->name}: {$product} subscription ends {$when}",
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.subscription.ending');
    }
}
