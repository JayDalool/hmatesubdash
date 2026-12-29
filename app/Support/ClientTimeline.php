<?php

namespace App\Support;

use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Everything that happened to one customer, newest first, from the records each area already
 * keeps. Each source is included only if the user may see that area.
 */
class ClientTimeline
{
    public const LABELS = [
        'subscription' => 'Subscription', 'note' => 'Note', 'reminder' => 'Reminder', 'quotation' => 'Quotation',
        'contract' => 'Contract', 'payment' => 'Payment', 'ticket' => 'Ticket', 'backup' => 'Backup',
        'access' => 'Live access', 'lead' => 'Lead',
    ];

    // The permission a kind needs on top of clients.view; for() checks the same ones.
    private const PERMISSIONS = [
        'quotation' => 'commercial.view', 'contract' => 'commercial.view', 'payment' => 'payments.view',
        'ticket' => 'tickets.view', 'backup' => 'backups.view', 'access' => 'access.view', 'lead' => 'leads.view',
    ];

    /** @return array<string, string> the kinds this user may see, with their labels */
    public static function types(User $user): array
    {
        return array_filter(self::LABELS, fn (string $kind) => ! isset(self::PERMISSIONS[$kind]) || $user->can(self::PERMISSIONS[$kind]), ARRAY_FILTER_USE_KEY);
    }

    // Only $limit events are returned, so a source reads at most its $limit newest records: the
    // newest events overall are among them. Records with the same time are taken in the order a
    // full read gave them ($ties, by id), so the result is the same as reading everything.
    public static function for(Client $client, User $user, ?string $type = null, int $limit = 200): Collection
    {
        $events = collect();
        $newest = fn ($query, string $column, string $ties = 'asc') => $query->orderByDesc($column)->orderBy('id', $ties)->limit($limit)->get();
        // Records the caller has loaded already (the client page loads these for its tabs) are used
        // as they are, with what is needed here loaded if missing.
        $loaded = fn (string $relation, array $with) => $client->relationLoaded($relation)
            ? $client->getRelation($relation)->loadMissing($with)
            : $client->{$relation}()->with($with)->get();
        $add = function (string $kind, $at, string $title, ?string $detail = null, ?string $url = null, ?string $by = null) use (&$events) {
            if ($at) {
                $events->push(compact('kind', 'at', 'title', 'detail', 'url', 'by'));
            }
        };

        foreach ($newest(\App\Models\ClientProductSubscriptionLog::with(['product', 'user'])->where('client_id', $client->id), 'created_at') as $log) {
            $add('subscription', $log->created_at, ucfirst(str_replace('_', ' ', $log->action)) . ($log->product ? " · {$log->product->name}" : ''), $log->note, route('subscription-history.index', $client), $log->user?->name);
        }
        foreach ($newest($client->notes()->with('user'), 'created_at') as $note) {
            $add('note', $note->created_at, 'Note', \Illuminate\Support\Str::limit($note->note, 200), null, $note->user?->name);
        }
        // The relation is newest first already.
        foreach ($client->reminderLogs()->orderBy('id')->limit($limit)->get() as $log) {
            $add('reminder', $log->sent_at, 'Reminder sent (' . str_replace(['ends_in_', '_'], ['', ' '], $log->kind) . ' days before end)', implode(', ', $log->recipients ?? []));
        }

        if ($user->can('commercial.view')) {
            foreach ($loaded('quotations', ['createdBy', 'items']) as $q) {
                $add('quotation', $q->created_at, "Quotation {$q->number} created", Money::format($q->total(), $q->currency), route('quotations.show', $q), $q->createdBy?->name);
                if ($q->decided_at) {
                    $add('quotation', $q->decided_at, "Quotation {$q->number} {$q->status}", null, route('quotations.show', $q));
                }
            }
            foreach ($loaded('contracts', ['createdBy']) as $c) {
                $add('contract', $c->created_at, "Contract {$c->number} created ({$c->statusLabel()})", Money::format($c->value, $c->currency), route('contracts.show', $c), $c->createdBy?->name);
            }
        }
        if ($user->can('payments.view')) {
            foreach ($loaded('payments', ['contract']) as $p) {
                $add('payment', $p->paid_at?->copy()->setTimeFrom($p->created_at), 'Payment ' . Money::format($p->amount, Money::paymentCurrency($p)),
                    collect([$p->contract?->number, $p->invoice_reference ? "Inv. {$p->invoice_reference}" : null, $p->method])->filter()->implode(' · '),
                    $p->contract && $user->can('commercial.view') ? route('contracts.show', $p->contract) : null);
            }
        }
        if ($user->can('tickets.view')) {
            // Two events a ticket: the newest opened and the newest resolved, then in the
            // relation's order (newest ticket first) as before.
            $tickets = $newest($client->tickets()->reorder(), 'created_at', 'desc')
                ->concat($newest($client->tickets()->reorder()->whereNotNull('resolved_at'), 'resolved_at', 'desc'))
                ->unique('id')->sortByDesc('id');
            foreach ($tickets as $t) {
                $add('ticket', $t->created_at, "Ticket {$t->number} opened · {$t->subject}", ucfirst($t->priority), route('tickets.show', $t));
                if ($t->resolved_at) {
                    $add('ticket', $t->resolved_at, "Ticket {$t->number} resolved", null, route('tickets.show', $t));
                }
            }
        }
        if ($user->can('backups.view')) {
            foreach ($client->backupTargets()->with(['checks' => fn ($q) => $q->where('status', '!=', 'successful'), 'followups'])->get() as $b) {
                foreach ($b->checks as $check) {
                    $add('backup', $check->checked_at, "Backup {$b->name}: " . config('backups.statuses.' . $check->status, $check->status), $check->note, route('backups.show', $b));
                }
                foreach ($b->followups as $f) {
                    $add('backup', $f->created_at, "Backup follow-up: {$f->action}", $f->resolved_at ? 'Resolved: ' . $f->resolution_note : null, route('backups.show', $b));
                }
            }
        }
        if ($user->can('access.view')) {
            foreach ($newest(\App\Models\AccessRequest::with('technician')->where('client_id', $client->id), 'created_at') as $a) {
                $add('access', $a->created_at, "Live access {$a->number}: {$a->statusLabel()}", \Illuminate\Support\Str::limit($a->reason, 150), route('access.show', $a), $a->technician?->name);
            }
        }
        if ($user->can('leads.view')) {
            foreach (\App\Models\Lead::where('client_id', $client->id)->get() as $lead) {
                $add('lead', $lead->converted_at, 'Converted from lead', $lead->source, route('leads.show', $lead));
            }
        }

        return $events->when($type, fn ($e) => $e->where('kind', $type))->sortByDesc('at')->take($limit)->values();
    }
}
