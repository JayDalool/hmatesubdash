<?php

namespace App\Services;

use App\Mail\NewTicketNotification;
use App\Models\ClientProductSubscription;
use App\Models\DocumentNumber;
use App\Models\Installation;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

// Every change to a ticket goes through here, so history, timestamps and webhooks stay consistent.
class TicketDesk
{
    /**
     * A ticket posted by an H-Mate installation. H-Mate's own ticket id makes this safe to
     * repeat: the same id returns the ticket already stored. Returns [ticket, created].
     */
    public static function fromHmate(Installation $installation, array $data): array
    {
        $find = fn () => Ticket::where('installation_id', $installation->id)->where('external_id', $data['external_id'])->first();

        [$ticket, $created] = self::createOnce($find, function () use ($installation, $data) {
            $ticket = new Ticket([
                'client_id' => $installation->client_id,
                'branch_id' => $installation->branch_id,
                'installation_id' => $installation->id,
                'client_product_subscription_id' => self::subscriptionFor($installation),
                'external_id' => $data['external_id'],
                'source' => 'hmate',
                'subject' => $data['subject'],
                'category' => $data['category'] ?? null,
                'priority' => $data['priority'] ?? 'medium',
                'status' => 'new',
                'reporter_name' => $data['reporter']['name'] ?? null,
                'reporter_email' => $data['reporter']['email'] ?? null,
            ]);
            $ticket->last_activity_at = now();
            DocumentNumber::save($ticket, 'T');

            $message = $ticket->messages()->create([
                'author_type' => 'customer',
                'author_name' => $data['reporter']['name'] ?? null,
                'body' => $data['body'],
                'external_id' => $data['message_external_id'] ?? null,
            ]);
            self::storeApiAttachments($message, $data['attachments'] ?? []);

            return $ticket;
        });

        if (! $created) {
            return [$ticket, false];
        }

        self::log($ticket, 'Ticket received from H-Mate', ['installation' => $installation->instance_id]);

        if ($to = \App\Support\Settings::ticketNotify()) {
            try {
                Mail::to($to)->send(new NewTicketNotification($ticket));
            } catch (Throwable $e) {
                // The ticket is stored. An error here would make H-Mate retry, get the stored
                // ticket back, and the email would never be sent; so report it and answer.
                report($e);
            }
        }

        return [$ticket, true];
    }

    /**
     * A customer reply from H-Mate. A repeated message id returns the stored message. A reply on
     * a resolved, closed or pending ticket opens it again. Returns [message, created].
     */
    public static function customerMessage(Ticket $ticket, array $data): array
    {
        $find = fn () => empty($data['external_id']) ? null : $ticket->messages()->where('external_id', $data['external_id'])->first();

        return self::createOnce($find, function () use ($ticket, $data) {
            $message = $ticket->messages()->create([
                'author_type' => 'customer',
                'author_name' => $data['author_name'] ?? $ticket->reporter_name,
                'body' => $data['body'],
                'external_id' => $data['external_id'] ?? null,
            ]);
            self::storeApiAttachments($message, $data['attachments'] ?? []);

            $wasStatus = $ticket->status;
            if (in_array($ticket->status, ['pending_customer', 'resolved', 'closed'], true)) {
                $ticket->status = 'open';
                $ticket->resolved_at = null;
                $ticket->closed_at = null;
            }
            $ticket->last_activity_at = now();
            $ticket->save();

            if ($wasStatus !== $ticket->status) {
                self::log($ticket, 'Reopened by customer reply', ['from' => $wasStatus, 'to' => $ticket->status]);
            }

            return $message;
        });
    }

    /**
     * A staff reply or internal note. Public replies count as the first response and are sent
     * to H-Mate; internal notes stay in HUB. Returns [message, delivery or null].
     */
    public static function staffReply(Ticket $ticket, User $user, string $body, bool $internal, ?string $statusAfter, array $files = []): array
    {
        $wasStatus = $ticket->status;
        $message = DB::transaction(function () use ($ticket, $user, $body, $internal, $files) {
            $message = $ticket->messages()->create([
                'author_type' => 'staff',
                'user_id' => $user->id,
                'body' => $body,
                'is_internal' => $internal,
            ]);
            foreach ($files as $file) {
                self::storeUpload($message, $file, $user);
            }

            if (! $internal && ! $ticket->first_response_at) {
                $ticket->first_response_at = now();
            }
            if (! $internal && $ticket->status === 'new') {
                $ticket->status = 'in_progress';
            }
            $ticket->last_activity_at = now();
            $ticket->save();

            return $message;
        });

        self::log($ticket, $internal ? 'Internal note added' : 'Reply sent', ['message_id' => $message->id], $user);
        if ($ticket->status !== $wasStatus) {
            // The first public reply moves a new ticket on; record it like any other status change.
            $change = ['from' => $wasStatus, 'to' => $ticket->status];
            self::log($ticket, self::describe('status', $change), $change + ['field' => 'status'], $user);
        }

        $delivery = $internal ? null : TicketWebhooks::message($ticket, $message->load('attachments', 'user'));

        if ($statusAfter && $statusAfter !== $ticket->status) {
            self::update($ticket, ['status' => $statusAfter], $user);
        }

        return [$message, $delivery];
    }

    /**
     * Status, priority, department, assignee and escalation. Each change goes to the history;
     * a status change is also sent to H-Mate.
     */
    public static function update(Ticket $ticket, array $changes, User $user): void
    {
        $labels = [];
        foreach (['status', 'priority', 'department', 'assigned_user_id', 'category'] as $field) {
            if (array_key_exists($field, $changes) && (string) $changes[$field] !== (string) $ticket->{$field}) {
                $labels[$field] = ['from' => $ticket->{$field}, 'to' => $changes[$field]];
                $ticket->{$field} = $changes[$field] === '' ? null : $changes[$field];
            }
        }

        if (array_key_exists('escalated', $changes) && (bool) $changes['escalated'] !== (bool) $ticket->escalated_at) {
            $ticket->escalated_at = $changes['escalated'] ? now() : null;
            $labels['escalated'] = ['from' => ! $changes['escalated'], 'to' => (bool) $changes['escalated']];
        }

        if ($labels === []) {
            return;
        }

        if (isset($labels['status'])) {
            $ticket->resolved_at = in_array($ticket->status, ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()) : null;
            $ticket->closed_at = $ticket->status === 'closed' ? now() : null;
        }
        $ticket->last_activity_at = now();
        $ticket->save();

        foreach ($labels as $field => $change) {
            self::log($ticket, self::describe($field, $change), $change + ['field' => $field], $user);
        }

        if (isset($labels['status'])) {
            TicketWebhooks::status($ticket);
        }
    }

    /**
     * H-Mate resends a request it got no answer to, so the same ticket or message can arrive
     * twice at once and both pass the "already stored?" check. The unique index stops the second
     * insert; that request then returns the row the first one stored. Returns [row, created].
     */
    private static function createOnce(Closure $find, Closure $create): array
    {
        if ($existing = $find()) {
            return [$existing, false];
        }

        try {
            return [DB::transaction($create), true];
        } catch (UniqueConstraintViolationException $e) {
            // Something else, such as a ticket number taken, is still an error.
            if ($existing = $find()) {
                return [$existing, false];
            }

            throw $e;
        }
    }

    // The client's subscription to the installation's product: the branch's own if it has one.
    private static function subscriptionFor(Installation $installation): ?int
    {
        $query = fn () => ClientProductSubscription::where('client_id', $installation->client_id)
            ->when($installation->product_id, fn ($q) => $q->where('product_id', $installation->product_id))
            ->orderByDesc('end_date')->orderByDesc('id');

        if ($installation->branch_id) {
            $id = $query()->where('branch_id', $installation->branch_id)->value('id');
            if ($id) {
                return $id;
            }
        }

        return $query()->whereNull('branch_id')->value('id');
    }

    // Attachments sent by H-Mate as base64; the API request has already checked type and size.
    private static function storeApiAttachments(TicketMessage $message, array $attachments): void
    {
        $disk = config('commercial.attachments_disk');
        foreach ($attachments as $file) {
            $bytes = base64_decode($file['content_base64'], true);
            // H-Mate on Windows can send a full path; keep only the file name.
            $name = mb_substr(basename(str_replace('\\', '/', $file['name'])), 0, 255);
            $path = "attachments/tickets/{$message->ticket_id}/" . Str::random(40) . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
            Storage::disk($disk)->put($path, $bytes);
            $message->attachments()->create([
                'original_name' => $name,
                'path' => $path,
                'mime_type' => $file['mime_type'] ?? null,
                'size' => strlen($bytes),
            ]);
        }
    }

    private static function storeUpload(TicketMessage $message, UploadedFile $file, User $user): void
    {
        $message->attachments()->create([
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'path' => $file->store("attachments/tickets/{$message->ticket_id}", config('commercial.attachments_disk')),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by_user_id' => $user->id,
        ]);
    }

    private static function describe(string $field, array $change): string
    {
        $value = fn ($v) => match ($field) {
            'status' => config("tickets.statuses.{$v}", $v ?? '—'),
            'priority' => config("tickets.priorities.{$v}.label", $v ?? '—'),
            'assigned_user_id' => $v ? (User::find($v)?->name ?? "user {$v}") : 'nobody',
            default => $v ?: '—',
        };

        return match ($field) {
            'escalated' => $change['to'] ? 'Escalated' : 'Escalation removed',
            'assigned_user_id' => 'Assigned to ' . $value($change['to']),
            default => ucfirst($field) . ': ' . $value($change['from']) . ' → ' . $value($change['to']),
        };
    }

    private static function log(Ticket $ticket, string $description, array $properties = [], ?User $user = null): void
    {
        activity('tickets')
            ->causedBy($user)
            ->performedOn($ticket)
            ->withProperties(['number' => $ticket->number] + $properties)
            ->log($description);
    }
}
