<?php

namespace App\Support;

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\ClientProductSubscription;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Reports shown on screen and exported as CSV. Each one needs the same permission as the screens
 * it summarises. None of them reads credentials.
 */
class Reports
{
    public const LIST = [
        'subscriptions' => ['title' => 'Subscriptions', 'can' => 'clients.view', 'filters' => ['product', 'status']],
        'renewals' => ['title' => 'Upcoming renewals', 'can' => 'clients.view', 'filters' => ['product', 'days']],
        'payments' => ['title' => 'Payments received', 'can' => 'payments.view', 'filters' => ['dates']],
        'balances' => ['title' => 'Contract balances', 'can' => 'commercial.view', 'filters' => []],
        'tickets' => ['title' => 'Support tickets', 'can' => 'tickets.view', 'filters' => ['dates']],
        'backups' => ['title' => 'Backup status', 'can' => 'backups.view', 'filters' => []],
        'leads' => ['title' => 'Sales pipeline', 'can' => 'leads.view', 'filters' => []],
        'access' => ['title' => 'Live access log', 'can' => 'access.view', 'filters' => ['dates']],
    ];

    /** @return array{0: array<string>, 1: Collection<array>} column headings and rows */
    public static function run(string $report, Request $request): array
    {
        $from = $request->date('from') ?? today()->startOfMonth();
        $to = ($request->date('to') ?? today())->endOfDay();
        $product = $request->integer('product_id') ?: null;
        $d = fn ($date) => $date?->format('Y-m-d');

        return match ($report) {
            'subscriptions' => [
                ['Client', 'Branch', 'Product', 'Plan', 'Term', 'Status', 'Start', 'End', 'Price'],
                ClientProductSubscription::with(['client', 'branch', 'product', 'plan'])
                    ->when($product, fn ($q) => $q->where('product_id', $product))->orderBy('end_date')->get()
                    ->when($request->query('status'), fn ($rows, $status) => $rows->where('calculated_status', $status))
                    ->map(fn ($s) => [$s->client?->name, $s->branch?->name, $s->product?->name, $s->plan?->name, ucfirst((string) $s->term),
                        ClientProductSubscription::statusLabel($s->calculated_status), $d($s->start_date), $d($s->end_date), $s->price]),
            ],
            'renewals' => [
                ['Client', 'Branch', 'Product', 'Plan', 'Ends', 'Days left', 'Price'],
                ClientProductSubscription::with(['client', 'branch', 'product', 'plan'])
                    ->when($product, fn ($q) => $q->where('product_id', $product))
                    ->whereNotIn('status', ClientProductSubscription::MANUAL_STATUSES)
                    ->whereDate('end_date', '>=', today())->whereDate('end_date', '<=', today()->addDays(max(1, $request->integer('days', 60))))
                    ->orderBy('end_date')->get()
                    ->map(fn ($s) => [$s->client?->name, $s->branch?->name, $s->product?->name, $s->plan?->name, $d($s->end_date), (int) today()->diffInDays($s->end_date), $s->price]),
            ],
            'payments' => [
                ['Date', 'Client', 'Branch', 'Contract', 'Amount', 'Currency', 'Method', 'Transaction ref.', 'Invoice ref.'],
                Payment::with(['client', 'branch', 'contract'])->whereBetween('paid_at', [$from, $to])->orderBy('paid_at')->get()
                    ->map(fn ($p) => [$d($p->paid_at), $p->client?->name, $p->branch?->name, $p->contract?->number, (float) $p->amount,
                        $p->contract?->currency ?? Settings::currency(), $p->method, $p->reference, $p->invoice_reference]),
            ],
            'balances' => [
                ['Contract', 'Client', 'Status', 'Value', 'Paid', 'Balance', 'Overdue', 'Next due', 'Currency'],
                Contract::with(['client', 'instalments', 'payments'])->whereIn('status', ['draft', 'active'])->orderBy('number')->get()
                    ->map(fn ($c) => [$c->number, $c->client?->name, $c->statusLabel(), (float) $c->value, $c->paidTotal(), $c->balance(),
                        $c->overdueAmount(), $d($c->nextDue()?->due_date), $c->currency]),
            ],
            'tickets' => [
                ['Ticket', 'Client', 'Subject', 'Source', 'Priority', 'Status', 'Assigned to', 'Opened', 'First reply', 'Resolved', 'Reply on time', 'Resolved on time'],
                Ticket::with(['client', 'assignee'])->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get()
                    ->map(fn ($t) => [$t->number, $t->client?->name, $t->subject, $t->source === 'hmate' ? 'H-Mate' : 'Staff', $t->priorityLabel(), $t->statusLabel(), $t->assignee?->name,
                        $t->created_at?->format('Y-m-d H:i'), $t->first_response_at?->format('Y-m-d H:i'), $t->resolved_at?->format('Y-m-d H:i'),
                        $t->first_response_at ? ($t->respondedLate() ? 'No' : 'Yes') : ($t->isResponseOverdue() ? 'No' : ''),
                        $t->resolved_at ? ($t->resolved_at->lte($t->resolutionDue()) ? 'Yes' : 'No') : ($t->isResolutionOverdue() ? 'No' : '')]),
            ],
            'backups' => [
                ['Client', 'Branch', 'Backup', 'Type', 'Schedule', 'State', 'Last success', 'Last checked', 'Open follow-ups'],
                BackupTarget::with(['client', 'branch'])->withCount('openFollowups')->orderBy('client_id')->get()
                    ->map(fn ($b) => [$b->client?->name, $b->branch?->name, $b->name, config('backups.types.' . $b->type), $b->schedule, $b->healthLabel(),
                        $b->last_success_at?->format('Y-m-d H:i'), $b->last_checked_at?->format('Y-m-d H:i'), $b->open_followups_count]),
            ],
            'leads' => [
                ['Company', 'Contact', 'Stage', 'Product', 'Expected value', 'Currency', 'Owner', 'Next follow-up', 'Source', 'Created'],
                Lead::with(['product', 'owner'])->orderBy('stage')->get()
                    ->map(fn ($l) => [$l->company_name, $l->contact_name, $l->stageLabel(), $l->product?->name, $l->expected_value !== null ? (float) $l->expected_value : null,
                        $l->currency, $l->owner?->name, $d($l->next_follow_up_on), $l->source, $d($l->created_at)]),
            ],
            'access' => [
                ['Request', 'Client', 'Environment', 'Requested by', 'Technician', 'Approver', 'Status', 'Minutes approved', 'Started', 'Ended', 'Minutes used', 'Outcome', 'Reason'],
                AccessRequest::with(['client', 'requester', 'technician', 'approver'])->whereBetween('created_at', [$from, $to])->orderBy('id')->get()
                    ->map(fn ($a) => [$a->number, $a->client?->name, ucfirst($a->environment), $a->requester?->name, $a->technician?->name, $a->approver?->name,
                        $a->statusLabel(), $a->approved_minutes, $a->started_at?->format('Y-m-d H:i'), $a->ended_at?->format('Y-m-d H:i'), $a->durationMinutes(),
                        AccessRequest::OUTCOMES[$a->outcome] ?? null, $a->reason]),
            ],
        };
    }
}
