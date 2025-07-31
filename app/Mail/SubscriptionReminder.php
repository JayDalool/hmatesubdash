<?php

namespace App\Mail;

use App\Models\Client;
use App\Models\SubscriptionPlan;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SubscriptionReminder extends Mailable
{
    use Queueable, SerializesModels;

    public $client;
    public $plan;
    public $daysLeft;

    /**
     * Create a new message instance.
     */
    public function __construct(Client $client, SubscriptionPlan $plan, $daysLeft)
    {
        $this->client = $client;
        $this->plan = $plan;
        $this->daysLeft = $daysLeft;
    }

    /**
     * Build the message.
     */
    public function build()
    {
        return $this->markdown('emails.subscription.reminder')
                    ->subject('Your Subscription is Expiring Soon')
                    ->with([
                        'client' => $this->client,
                        'plan' => $this->plan,
                        'daysLeft' => $this->daysLeft,
                    ]);
    }
}
