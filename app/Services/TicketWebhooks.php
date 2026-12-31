<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Installation;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\WebhookDelivery;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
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
                'created_at' => $message->created_at?->copy()->utc()->toIso8601String(),
                'attachments' => $message->attachments->map(fn ($a) => self::attachmentPayload($a))->values()->all(),
            ],
        ]);
    }

    // Also used by the ticket API, so a resync after missed webhooks can fetch the same files.
    public static function attachmentPayload(Attachment $attachment): array
    {
        return [
            'name' => $attachment->original_name,
            'size' => $attachment->size,
            'mime_type' => $attachment->mime_type,
            // H-Mate downloads the file from HUB with this link for 7 days. The signature covers the
            // path and query only, so the link works at the public API address, whichever
            // address the staff member (or the scheduler) was using when it was made.
            'url' => rtrim(config('tickets.api_url') ?: config('app.url'), '/')
                . URL::temporarySignedRoute('api.attachments.show', now()->addDays(7), ['attachment' => $attachment->id], absolute: false),
        ];
    }

    public static function status(Ticket $ticket): ?WebhookDelivery
    {
        return self::send($ticket->installation, $ticket, 'ticket.status', ['ticket' => self::ticketPayload($ticket)]);
    }

    public static function ping(Installation $installation): WebhookDelivery
    {
        return self::send($installation, null, 'ping', ['message' => 'Test delivery from JCT HUB'], force: true);
    }

    // Returns false when this call did not make the try: another sender (the scheduled retry, a
    // retry by hand, a double click) is sending it or already took it, or it is no longer pending.
    public static function attempt(WebhookDelivery $delivery): bool
    {
        $lock = self::sendLock($delivery);
        if (! $lock->get()) {
            return false;
        }

        try {
            return self::attemptHoldingLock($delivery);
        } finally {
            $lock->release();
        }
    }

    // One try at a time per delivery, across processes (web requests and webhooks:retry): a try
    // still waiting for H-Mate holds it, so a second sender skips instead of sending again.
    // It outlasts the longest try (connect plus response timeout), so it cannot lapse mid-try.
    private static function sendLock(WebhookDelivery $delivery): Lock
    {
        return Cache::lock("webhook-delivery:{$delivery->id}", (int) config('tickets.webhook_timeout_seconds') + 30);
    }

    private static function attemptHoldingLock(WebhookDelivery $delivery): bool
    {
        $installation = $delivery->installation;
        if (! $installation?->sendsWebhooks()) {
            // Waiting will not change this; a retry by hand still works once the installation is fixed.
            self::giveUp($delivery, $installation?->status === 'retired' ? 'Installation retired.' : 'The installation has no webhook URL or secret.');

            return true;
        }

        // Claim the try: the update needs the attempt count this copy was loaded with, so a copy
        // loaded before another sender's (finished) try sends nothing.
        // (A delivery just created has no attempts value in memory; the column defaults to 0.)
        $attempts = (int) $delivery->attempts;
        $claimed = WebhookDelivery::whereKey($delivery->id)
            ->where('status', 'pending')
            ->where('attempts', $attempts)
            ->update(['attempts' => $attempts + 1]);
        if (! $claimed) {
            return false;
        }
        $delivery->forceFill(['attempts' => $attempts + 1])->syncOriginalAttribute('attempts');

        $payload = $delivery->payload;
        if ($delivery->ticket) {
            // A retry can arrive after newer events, so it carries the ticket as it is now.
            $payload['ticket'] = self::ticketPayload($delivery->ticket);
        }

        $body = json_encode(['event' => $delivery->event, 'delivery_id' => $delivery->id, 'installation' => $installation->instance_id] + $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) now()->timestamp;

        // Checked on every try, not only when the URL was saved: the host's DNS can change.
        $curl = self::curlOptions($installation->webhook_url);
        if ($curl === null) {
            self::failed($delivery, null, 'Not sent: the webhook host does not resolve, or is not a public address.');

            return true;
        }

        try {
            $response = Http::timeout(config('tickets.webhook_timeout_seconds'))
                ->connectTimeout(3)
                // A redirect would reach a host that was never checked.
                ->withoutRedirecting()
                ->withOptions(['curl' => $curl])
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

                return true;
            }

            self::failed($delivery, $response->status(), mb_substr(trim($response->body()), 0, 500) ?: 'HTTP ' . $response->status());
        } catch (Throwable $e) {
            self::failed($delivery, null, mb_substr($e->getMessage(), 0, 500));
        }

        return true;
    }

    /**
     * A retry by hand, from the installation page or the ticket page. A delivery that already
     * arrived is not sent again. Returns [flash level, message].
     */
    public static function retryByHand(WebhookDelivery $delivery): array
    {
        $busy = ['success', 'Already being sent; check again in a minute.'];
        $lock = self::sendLock($delivery);
        if (! $lock->get()) {
            return $busy;
        }

        try {
            // Checked in the update itself: the copy shown on the page can be older than the row.
            $reopened = WebhookDelivery::whereKey($delivery->id)->where('status', '!=', 'delivered')
                ->update(['status' => 'pending', 'next_attempt_at' => now()->addMinute()]);
            if (! $reopened) {
                return ['success', 'Already delivered; not sent again.'];
            }

            $delivery->refresh();
            if (! self::attemptHoldingLock($delivery)) {
                return $busy;
            }
            $delivery->refresh();

            return $delivery->status === 'delivered' ? ['success', 'Delivered.'] : ['error', 'Still failing: ' . $delivery->last_error];
        } finally {
            $lock->release();
        }
    }

    public static function allowsUrl(string $url): bool
    {
        return self::curlOptions($url) !== null;
    }

    /**
     * Staff enter webhook URLs and see what the far end answers, so a URL that reaches HUB's own
     * network (localhost, the cloud metadata address, the LAN) must never be called. Returns the
     * curl options for the request, or null when the host is, or resolves to, an address that is
     * not public. A host that does not resolve is refused too: curl would look it up again on its
     * own, unpinned, and could get a different answer (or map *.localhost to 127.0.0.1 itself).
     */
    private static function curlOptions(string $url): ?array
    {
        try {
            // The same parser the HTTP client uses, so the host checked is the host called.
            $uri = new Uri($url);
        } catch (Throwable) {
            return null;
        }

        // The host as curl will connect to it, and the same name without a final dot for the
        // checks ("localhost." is localhost).
        $requestHost = trim($uri->getHost(), '[]');
        $host = rtrim($requestHost, '.');
        if ($host === '') {
            return null;
        }
        $private = config('tickets.webhook_allow_private');
        if (! $private && ($host === 'localhost' || str_ends_with($host, '.localhost'))) {
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            // "8.8.8.8." is not an address to curl but a name it would look up itself, unchecked.
            if ($requestHost !== $host) {
                return null;
            }

            return self::isAllowedAddress($host) ? [] : null;
        }

        // IPv4 only: AAAA records are not checked here, so they must not be used either.
        $options = [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4];
        $addresses = self::resolve($host);
        if (! $addresses && ! $private) {
            return null;
        }
        foreach ($addresses as $address) {
            if (! self::isAllowedAddress($address)) {
                return null;
            }
        }
        if ($addresses) {
            // Connect to the address just checked, so DNS cannot change between check and connect.
            // The pin must name the host exactly as requested: curl does not match "example.com"
            // to a request for "example.com." and would look that up again itself.
            $port = $uri->getPort() ?? ($uri->getScheme() === 'http' ? 80 : 443);
            $options[CURLOPT_RESOLVE] = ["{$requestHost}:{$port}:{$addresses[0]}"];
        }

        return $options;
    }

    // Tests set this to map their example hosts to an address; null uses DNS.
    public static ?\Closure $resolver = null;

    private static function resolve(string $host): array
    {
        return self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []);
    }

    private static function isAllowedAddress(string $ip): bool
    {
        return config('tickets.webhook_allow_private') || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    public static function retryDue(): int
    {
        $due = WebhookDelivery::with('installation')
            ->where('status', 'pending')
            ->where('next_attempt_at', '<=', now())
            ->orderBy('next_attempt_at')
            ->limit(100)
            ->get();

        // Each try is claimed when it starts, so a row sent by hand while this run works through
        // the list is not sent again from the list's older copy.
        return $due->filter(fn ($delivery) => self::attempt($delivery))->count();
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
            // Not due yet, so the every-minute webhooks:retry cannot send it again while the try
            // below is still waiting for H-Mate. attempt() sets the real next time on failure.
            'next_attempt_at' => now()->addMinute(),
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

    private static function giveUp(WebhookDelivery $delivery, string $error): void
    {
        $delivery->forceFill(['status' => 'failed', 'next_attempt_at' => null, 'last_response_code' => null, 'last_error' => $error])->save();
    }

    private static function ticketPayload(Ticket $ticket): array
    {
        return [
            'number' => $ticket->number,
            'external_id' => $ticket->external_id,
            'status' => $ticket->status,
            'status_label' => $ticket->statusLabel(),
            'priority' => $ticket->priority,
            // The same value as updated_at in the API's answers, so H-Mate can compare the two.
            // UTC, as every time in the API and webhooks, whatever APP_TIMEZONE is.
            'updated_at' => $ticket->last_activity_at?->copy()->utc()->toIso8601String(),
        ];
    }
}
