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

    public static function for(Client $client, User $user, ?string $type = null, int $limit = 200): Collection
    {
        $events = collect();
        $add = function (string $kind, $at, string $title, ?string $detail = null, ?string $url = null, ?string $by = null) use (&$events) {
            if ($at) {
                $events->push(compact('kind', 'at', 'title', 'detail', 'url', 'by'));
            }
        };

        foreach (\App\Models\ClientProductSubscriptionLog::with(['product', 'user'])->where('client_id', $client->id)->get() as $log) {
            $add('subscription', $log->created_at, ucfirst(str_replace('_', ' ', $log->action)) . ($log->product ? " · {$log->product->name}" : ''), $log->note, route('subscription-history.index', $client), $log->user?->name);
        }
        foreach ($client->notes()->with('user')->get() as $note) {
            $add('note', $note->created_at, 'Note', \Illuminate\Support\Str::limit($note->note, 200), null, $note->user?->name);
        }
        foreach ($client->reminderLogs()->get() as $log) {
            $add('reminder', $log->sent_at, 'Reminder sent (' . str_replace(['ends_in_', '_'], ['', ' '], $log->kind) . ' days before end)', implode(', ', $log->recipients ?? []));
        }

        if ($user->can('commercial.view')) {
            foreach ($client->quotations()->with(['createdBy', 'items'])->get() as $q) {
                $add('quotation', $q->created_at, "Quotation {$q->number} created", Money::format($q->total(), $q->currency), route('quotations.show', $q), $q->createdBy?->name);
                if ($q->decided_at) {
                    $add('quotation', $q->decided_at, "Quotation {$q->number} {$q->status}", null, route('quotations.show', $q));
                }
            }
            foreach ($client->contracts()->with('createdBy')->get() as $c) {
                $add('contract', $c->created_at, "Contract {$c->number} created ({$c->statusLabel()})", Money::format($c->value, $c->currency), route('contracts.show', $c), $c->createdBy?->name);
            }
        }
        if ($user->can('payments.view')) {
            foreach ($client->payments()->with('contract')->get() as $p) {
                $add('payment', $p->paid_at?->copy()->setTimeFrom($p->created_at), 'Payment ' . Money::format($p->amount, Money::paymentCurrency($p)),
                    collect([$p->contract?->number, $p->invoice_reference ? "Inv. {$p->invoice_reference}" : null, $p->method])->filter()->implode(' · '),
                    $p->contract && $user->can('commercial.view') ? route('contracts.show', $p->contract) : null);
            }
        }
        if ($user->can('tickets.view')) {
            foreach ($client->tickets()->get() as $t) {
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
            foreach (\App\Models\AccessRequest::with('technician')->where('client_id', $client->id)->get() as $a) {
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
