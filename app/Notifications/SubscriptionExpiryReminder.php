<?php
namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class SubscriptionExpiryReminder extends Notification implements ShouldQueue
{
    use Queueable;

    protected $client;

    public function __construct($client)
    {
        $this->client = $client;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
                    ->subject('Your Subscription is Expiring Soon')
                    ->greeting('Hello ' . $this->client->name)
                    ->line('Your current subscription will expire soon.')
                    ->line('Please renew or contact us for further assistance.')
                    ->action('Manage Subscription', url('/clients/' . $this->client->id . '/subscription'))
                    ->line('Thank you for using our service!');
    }


    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
