<?php

namespace App\Services;

use App\Models\Installation;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Throwable;

/*
 * Sends ticket changes to the customer's H-Mate through its webhook URL.
 *
 * Every delivery is stored first, then tried once straight away. Failures are retried by the
 * scheduled `webhooks:retry` command with growing delays (config/tickets.php), and the
 * installation page lists failed deliveries with a retry button.
 *
 * Each request carries:
 *   X-Hub-Event:     ticket.message | ticket.status | ping
 *   X-Hub-Delivery:  delivery id (the same on every retry; H-Mate should ignore repeats)
 *   X-Hub-Timestamp: unix seconds
 *   X-Hub-Signature: sha256=HMAC-SHA256(webhook secret, "{timestamp}.{raw body}")
 */
class TicketWebhooks
{
    public static function message(Ticket $ticket, TicketMessage $message): ?WebhookDelivery
    {
        return self::send($ticket->installation, $ticket, 'ticket.message', [
            'ticket' => self::ticketPayload($ticket),
            'message' => [
                'id' => $message->id,
                'body' => $message->body,
                'author_name' => $message->authorLabel(),
                'created_at' => $message->created_at?->toIso8601String(),
                'attachments' => $message->attachments->map(fn ($a) => [
                    'name' => $a->original_name,
                    'size' => $a->size,
                    'mime_type' => $a->mime_type,
                    // H-Mate downloads the file from HUB with this link for 7 days.
                    'url' => URL::temporarySignedRoute('api.attachments.show', now()->addDays(7), ['attachment' => $a->id]),
                ])->values()->all(),
            ],
        ]);
    }

    public static function status(Ticket $ticket): ?WebhookDelivery
    {
        return self::send($ticket->installation, $ticket, 'ticket.status', ['ticket' => self::ticketPayload($ticket)]);
    }

    public static function ping(Installation $installation): WebhookDelivery
    {
        return self::send($installation, null, 'ping', ['message' => 'Test delivery from JCT HUB'], force: true);
    }

    public static function attempt(WebhookDelivery $delivery): void
    {
        $installation = $delivery->installation;
        if (! $installation?->webhook_url || ! $installation->webhook_secret) {
            self::failed($delivery, null, 'The installation has no webhook URL or secret.');

            return;
        }

        $body = json_encode(['event' => $delivery->event, 'delivery_id' => $delivery->id, 'installation' => $installation->instance_id] + $delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) now()->timestamp;
        $delivery->increment('attempts');

        try {
            $response = Http::timeout(config('tickets.webhook_timeout_seconds'))
                ->connectTimeout(3)
                ->withHeaders([
                    'X-Hub-Event' => $delivery->event,
                    'X-Hub-Delivery' => (string) $delivery->id,
                    'X-Hub-Timestamp' => $timestamp,
                    'X-Hub-Signature' => 'sha256=' . hash_hmac('sha256', "{$timestamp}.{$body}", $installation->webhook_secret),
                ])
                ->withBody($body, 'application/json')
                ->post($installation->webhook_url);

            if ($response->successful()) {
                $delivery->forceFill([
                    'status' => 'delivered', 'delivered_at' => now(), 'next_attempt_at' => null,
                    'last_response_code' => $response->status(), 'last_error' => null,
                ])->save();

                return;
            }

            self::failed($delivery, $response->status(), mb_substr(trim($response->body()), 0, 500) ?: 'HTTP ' . $response->status());
        } catch (Throwable $e) {
            self::failed($delivery, null, mb_substr($e->getMessage(), 0, 500));
        }
    }

    public static function retryDue(): int
    {
        $due = WebhookDelivery::with('installation')
            ->where('status', 'pending')
            ->where('next_attempt_at', '<=', now())
            ->orderBy('next_attempt_at')
            ->limit(100)
            ->get();

        $due->each(fn ($delivery) => self::attempt($delivery));

        return $due->count();
    }

    private static function send(?Installation $installation, ?Ticket $ticket, string $event, array $payload, bool $force = false): ?WebhookDelivery
    {
        if (! $installation || (! $force && ! $ticket?->syncsToHmate())) {
            return null;
        }

        $delivery = WebhookDelivery::create([
            'installation_id' => $installation->id,
            'ticket_id' => $ticket?->id,
            'event' => $event,
            'payload' => $payload,
            'status' => 'pending',
            'next_attempt_at' => now(),
        ]);

        self::attempt($delivery);

        return $delivery->fresh();
    }

    private static function failed(WebhookDelivery $delivery, ?int $code, string $error): void
    {
        $delays = config('tickets.webhook_retry_minutes');
        $giveUp = $delivery->attempts > count($delays);

        $delivery->forceFill([
            'status' => $giveUp ? 'failed' : 'pending',
            'next_attempt_at' => $giveUp ? null : now()->addMinutes($delays[$delivery->attempts - 1] ?? end($delays)),
            'last_response_code' => $code,
            'last_error' => $error,
        ])->save();
    }

    private static function ticketPayload(Ticket $ticket): array
    {
        return [
            'number' => $ticket->number,
            'external_id' => $ticket->external_id,
            'status' => $ticket->status,
            'status_label' => $ticket->statusLabel(),
            'priority' => $ticket->priority,
        ];
    }
}
