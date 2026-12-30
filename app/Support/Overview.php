<?php

namespace App\Support;

use App\Models\AccessRequest;
use App\Models\BackupFollowup;
use App\Models\BackupTarget;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the dashboard. Each block is only built for users who may see that area, so a
 * support user never gets commercial figures and sales never get technical ones. The same goes
 * for the "needs attention" items, which each area adds while it builds its block.
 */
class Overview
{
    public const ATTENTION_LIMIT = 8;

    public const RENEWAL_MONTHS = 6;

    public const PAYMENT_MONTHS = 12;

    // Kinds of "needs attention" item: severity and label. Within a severity, the order here is
    // the urgency order.
    public const ATTENTION_KINDS = [
        'ticket_critical' => ['critical', 'Critical'],
        'contract_overdue' => ['critical', 'Overdue'],
        'subscription_expired' => ['critical', 'Expired'],
        'backup_failed' => ['serious', 'Backup failed'],
        'access_waiting' => ['warning', 'Approval'],
        'access_summary' => ['warning', 'Summary owed'],
        'backup_outdated' => ['warning', 'Out of date'],
        'backup_not_configured' => ['warning', 'Not configured'],
        'ticket_past_target' => ['warning', 'Past target'],
        'subscription_expiring' => ['warning', 'Expiring'],
        'lead_follow_up' => ['info', 'Follow-up'],
        'backup_unknown' => ['info', 'No result yet'],
    ];

    private const SEVERITY_ORDER = ['critical' => 0, 'serious' => 1, 'warning' => 2, 'info' => 3];

    private const PER_TERM = ['monthly' => ' / month', 'annual' => ' / year'];

    // Contracts whose overdue instalments count; the payments:overdue email uses the same set.
    public const OPEN_CONTRACT_STATUSES = ['draft', 'active'];

    public static function for(User $user, ?int $productId = null): array
    {
        $blocks = ['products' => Product::orderBy('name')->get(['id', 'name']), 'product_id' => $productId];
        $attention = [];
        $attentionTotal = 0;

        // Counted in SQL rather than by loading every subscription with its relations, which took
        // over a second with a few thousand subscriptions. Only the rows shown are loaded.
        $subscriptions = fn () => ClientProductSubscription::query()->when($productId, fn ($q) => $q->where('product_id', $productId));
        $byStatus = self::countByStatus($subscriptions());
        $blocks['subscriptions'] = [
            'by_status' => $byStatus,
            'renewal_months' => self::renewalMonths($subscriptions()),
            'renewals' => $subscriptions()->with(['client:id,name', 'branch:id,name'])
                ->whereNotIn('status', ClientProductSubscription::MANUAL_STATUSES)
                ->whereDate('end_date', '>=', today())->whereDate('end_date', '<', self::renewalWindowEnd())
                ->orderBy('end_date')->orderBy('id')->limit(5)->get(),
        ];
        array_push($attention, ...self::subscriptionItems($user, $subscriptions));
        $attentionTotal += ($byStatus['expired'] ?? 0) + ($byStatus['expiring'] ?? 0);

        if ($user->can('commercial.view')) {
            $open = Contract::with(['client:id,name', 'instalments', 'payments'])->whereIn('status', self::OPEN_CONTRACT_STATUSES)->get();
            $overdue = $open->map(fn ($c) => ['contract' => $c, 'amount' => $c->overdueAmount(), 'currency' => $c->currency]); // the schedule once per contract
            $late = $overdue->filter(fn ($o) => $o['amount'] > 0);
            $blocks['commercial'] = [
                'open_contracts' => $open->count(),
                'balance' => Money::byCurrency($open, fn ($c) => $c->balance(), fn ($c) => $c->currency),
                'overdue' => Money::byCurrency($overdue, fn ($o) => $o['amount'], fn ($o) => $o['currency']),
                'overdue_contracts' => $late->count(),
            ];
            array_push($attention, ...$late->map(fn ($o) => self::contractItem($user, $o['contract'], $o['amount'])));
            $attentionTotal += $late->count();
        }

        if ($user->can('payments.view')) {
            $blocks['payments'] = self::payments();
        }

        if ($user->can('tickets.view')) {
            $open = Ticket::with('client:id,name')->whereIn('status', Ticket::OPEN_STATUSES)->get();
            $urgent = $open->filter(fn (Ticket $t) => self::isUrgent($t));
            $blocks['tickets'] = [
                'open' => $open->count(),
                'overdue' => $open->filter->isOverdue()->count(),
                'critical' => $open->where('priority', 'critical')->count(),
                'by_status' => collect(Ticket::OPEN_STATUSES)->mapWithKeys(fn ($s) => [$s => $open->where('status', $s)->count()])->all(),
                // Most urgent first; priorities without an open ticket are left out.
                'by_priority' => collect(array_reverse(array_keys(config('tickets.priorities'))))
                    ->mapWithKeys(fn ($p) => [$p => $open->where('priority', $p)->count()])->filter()->all(),
                'resolved_this_month' => Ticket::where('resolved_at', '>=', today()->startOfMonth())->count(),
            ];
            array_push($attention, ...$urgent->map(fn (Ticket $t) => self::ticketItem($t)));
            $attentionTotal += $urgent->count();
        }

        if ($user->can('backups.view')) {
            $targets = BackupTarget::with('client:id,name')->orderBy('name')->get();
            $health = $targets->mapWithKeys(fn (BackupTarget $t) => [$t->id => $t->health()]);
            $worstFirst = array_flip(['failed', 'outdated', 'not_configured', 'unknown', 'ok']);
            $blocks['backups'] = [
                'tracked' => $targets->count(),
                'at_risk' => $targets->filter->atRisk()->count(),
                'overdue_followups' => BackupFollowup::whereNull('resolved_at')->whereDate('due_date', '<', today())->count(),
                'by_health' => collect($worstFirst)->map(fn ($i, $h) => $health->filter(fn ($v) => $v === $h)->count())->filter()->all(),
                // Worst first, so the rows shown are the ones that need someone.
                'targets' => $targets->sortBy(fn (BackupTarget $t) => [$worstFirst[$health[$t->id]], $t->name])->values()
                    ->map(fn (BackupTarget $t) => ['target' => $t, 'health' => $health[$t->id]])->all(),
            ];
            $risky = $targets->filter(fn (BackupTarget $t) => $health[$t->id] !== 'ok');
            array_push($attention, ...$risky->map(fn (BackupTarget $t) => self::backupItem($t, $health[$t->id])));
            $attentionTotal += $risky->count();
        }

        if ($user->can('leads.view')) {
            $currency = Settings::currency();
            $groups = Lead::open()->groupBy('stage', 'currency')
                ->select('stage', 'currency', DB::raw('count(*) as leads'), DB::raw('coalesce(sum(expected_value), 0) as value'))->get();
            $due = fn () => Lead::open()->whereDate('next_follow_up_on', '<=', today());
            $dueCount = $due()->count();
            $blocks['leads'] = [
                'open' => (int) $groups->sum('leads'),
                // Per currency: each lead keeps the currency it was entered in.
                'value' => Money::byCurrency($groups, fn ($g) => $g->value, fn ($g) => $g->currency),
                'currency' => $currency,
                // The stage bars are in the Settings currency; leads in another currency are only in
                // the per-currency total.
                'by_stage' => collect(config('leads.stages'))->except(Lead::CLOSED)->map(fn ($label, $stage) => [
                    'label' => $label,
                    'leads' => (int) $groups->where('stage', $stage)->sum('leads'),
                    'value' => round((float) $groups->where('stage', $stage)->where('currency', $currency)->sum('value'), 2),
                ])->all(),
                'other_currencies' => $groups->map(fn ($g) => $g->currency ?: '—')->unique()->reject(fn ($c) => $c === $currency)->sort()->values()->all(),
                'due' => $dueCount,
                'won_this_month' => Lead::where('stage', 'won')->where('won_at', '>=', today()->startOfMonth())->count(),
            ];
            $leads = $due()->orderBy('next_follow_up_on')->orderBy('id')->limit(self::ATTENTION_LIMIT)->get();
            array_push($attention, ...$leads->map(fn (Lead $l) => self::leadItem($l)));
            $attentionTotal += $dueCount;
        }

        if ($user->can('access.view')) {
            $owed = fn () => self::summariesOwed();
            $blocks['access'] = [
                'pending' => AccessRequest::where('status', 'pending')->count(),
                'live' => AccessRequest::whereIn('status', AccessRequest::LIVE)->where('expires_at', '>', now())->count(),
                'summaries_owed' => $owed()->count(),
            ];
            $waiting = AccessRequest::with(['client:id,name', 'requester:id,name'])->where('status', 'pending')
                ->orderBy('created_at')->orderBy('id')->limit(self::ATTENTION_LIMIT)->get();
            array_push($attention, ...$waiting->map(fn (AccessRequest $a) => self::accessItem($user, $a)));
            $attentionTotal += $blocks['access']['pending'];
            $unwritten = $owed()->with(['client:id,name', 'technician:id,name'])->orderBy('ended_at')->orderBy('id')->limit(self::ATTENTION_LIMIT)->get();
            array_push($attention, ...$unwritten->map(fn (AccessRequest $a) => self::summaryItem($user, $a)));
            $attentionTotal += $blocks['access']['summaries_owed'];
        }

        $blocks['attention'] = ['items' => self::mostUrgent($attention), 'total' => $attentionTotal];

        return $blocks;
    }

    /**
     * The "needs attention" items for one client: the dashboard's rules, wording and order, each
     * kind behind the same permission, for this client's records only. Leads are left out: a
     * lead that names a client has been converted, so it is closed.
     *
     * @return array{items: array, total: int}
     */
    public static function attentionFor(User $user, Client $client): array
    {
        // Every record here is this client's: it is given $client rather than reading the client again.
        $ofClient = fn ($records) => $records->each->setRelation('client', $client);
        $subscriptions = fn () => ClientProductSubscription::query()->where('client_id', $client->id);
        $attention = self::subscriptionItems($user, $subscriptions, $client);
        $byStatus = self::countByStatus($subscriptions());
        $total = ($byStatus['expired'] ?? 0) + ($byStatus['expiring'] ?? 0);

        if ($user->can('commercial.view')) {
            $open = $ofClient(Contract::with(['instalments', 'payments'])->where('client_id', $client->id)
                ->whereIn('status', self::OPEN_CONTRACT_STATUSES)->get());
            foreach ($open as $contract) {
                if (($amount = $contract->overdueAmount()) > 0) {
                    $attention[] = self::contractItem($user, $contract, $amount);
                    $total++;
                }
            }
        }

        if ($user->can('tickets.view')) {
            $urgent = $ofClient(Ticket::where('client_id', $client->id)->whereIn('status', Ticket::OPEN_STATUSES)->get())
                ->filter(fn (Ticket $t) => self::isUrgent($t));
            array_push($attention, ...$urgent->map(fn (Ticket $t) => self::ticketItem($t)));
            $total += $urgent->count();
        }

        if ($user->can('backups.view')) {
            foreach ($ofClient(BackupTarget::where('client_id', $client->id)->orderBy('name')->get()) as $target) {
                if (($health = $target->health()) !== 'ok') {
                    $attention[] = self::backupItem($target, $health);
                    $total++;
                }
            }
        }

        if ($user->can('access.view')) {
            $pending = fn () => AccessRequest::where('client_id', $client->id)->where('status', 'pending');
            $owed = fn () => self::summariesOwed()->where('client_id', $client->id);
            $waiting = $ofClient($pending()->with('requester:id,name')->orderBy('created_at')->orderBy('id')->limit(self::ATTENTION_LIMIT)->get());
            array_push($attention, ...$waiting->map(fn (AccessRequest $a) => self::accessItem($user, $a)));
            $unwritten = $ofClient($owed()->with('technician:id,name')->orderBy('ended_at')->orderBy('id')->limit(self::ATTENTION_LIMIT)->get());
            array_push($attention, ...$unwritten->map(fn (AccessRequest $a) => self::summaryItem($user, $a)));
            $total += $pending()->count() + $owed()->count();
        }

        // The page is about this client, so its name is left out of each item's details.
        $items = array_map(fn (array $item) => ['meta' => $item['meta_without_client']] + $item, self::mostUrgent($attention));

        return ['items' => $items, 'total' => $total];
    }

    // Counts per calculated status. The status depends only on the stored status and the end
    // date, so rows are grouped on those and the model's own rule decides once per group.
    public static function countByStatus(Builder $subscriptions): array
    {
        $groups = $subscriptions->toBase()
            ->select('status', 'term', DB::raw('date(end_date) as end_day'), DB::raw('count(*) as subscriptions'))
            ->groupBy('status', 'term', DB::raw('date(end_date)'))->get();

        $counts = [];
        foreach ($groups as $group) {
            $status = (new ClientProductSubscription)->forceFill(['status' => $group->status, 'term' => $group->term, 'end_date' => $group->end_day])->calculated_status;
            $counts[$status] = ($counts[$status] ?? 0) + (int) $group->subscriptions;
        }

        return $counts;
    }

    // The renewals chart covers this month and the next five, from today: a subscription that
    // ended earlier this month is expired, not due.
    public static function renewalWindowEnd(): Carbon
    {
        return today()->startOfMonth()->addMonths(self::RENEWAL_MONTHS);
    }

    // Subscription value due per month by the current end date, at the current price. Suspended,
    // cancelled and terminated subscriptions are not renewing. Summed per day in SQL (the same on
    // SQLite and MySQL), then per month here.
    public static function renewalMonths(Builder $subscriptions): array
    {
        $days = $subscriptions->toBase()
            ->whereNotIn('status', ClientProductSubscription::MANUAL_STATUSES)
            ->whereDate('end_date', '>=', today())->whereDate('end_date', '<', self::renewalWindowEnd())
            ->select(DB::raw('date(end_date) as end_day'), DB::raw('count(*) as subscriptions'), DB::raw('coalesce(sum(price), 0) as value'))
            ->groupBy(DB::raw('date(end_date)'))->get();

        return collect(range(0, self::RENEWAL_MONTHS - 1))->map(function ($i) use ($days) {
            $month = today()->startOfMonth()->addMonths($i);
            $in = $days->filter(fn ($d) => str_starts_with((string) $d->end_day, $month->format('Y-m')));

            return ['month' => $month, 'subscriptions' => (int) $in->sum('subscriptions'), 'value' => round((float) $in->sum('value'), 2)];
        })->all();
    }

    // Payments of the last twelve calendar months, this one included. Totals per currency for the
    // tiles; the chart is in the Settings currency and names the currencies it leaves out.
    // Grouped by month here rather than with a SQL date function, so SQLite and MySQL agree.
    public static function payments(): array
    {
        $currency = Settings::currency();
        $months = collect(range(self::PAYMENT_MONTHS - 1, 0))->map(fn ($back) => today()->startOfMonth()->subMonths($back));
        $payments = Payment::with('contract:id,currency')
            ->where('paid_at', '>=', $months->first()->toDateString())
            ->where('paid_at', '<', today()->startOfMonth()->addMonth()->toDateString())
            ->get(['id', 'amount', 'currency', 'contract_id', 'paid_at']);

        $totals = fn (Carbon $month) => Money::byCurrency(
            $payments->filter(fn ($p) => $p->paid_at->format('Y-m') === $month->format('Y-m')),
            fn ($p) => $p->amount,
            fn ($p) => Money::paymentCurrency($p),
        );

        return [
            'this_month' => $totals($months->last()),
            'last_month' => $totals($months[self::PAYMENT_MONTHS - 2]),
            'currency' => $currency,
            'by_month' => $months->map(fn (Carbon $m) => ['month' => $m, 'amount' => $totals($m)[$currency] ?? 0.0])->all(),
            'other_currencies' => $payments->map(fn ($p) => Money::paymentCurrency($p))->unique()->reject(fn ($c) => $c === $currency)->sort()->values()->all(),
        ];
    }

    // Most urgent first, at most ATTENTION_LIMIT.
    public static function mostUrgent(array $items): array
    {
        $kinds = array_flip(array_keys(self::ATTENTION_KINDS));
        $rank = fn ($i) => [self::SEVERITY_ORDER[$i['severity']], $kinds[$i['kind']], $i['sort']];
        usort($items, fn ($a, $b) => $rank($a) <=> $rank($b));

        return array_slice($items, 0, self::ATTENTION_LIMIT);
    }

    // Expired (latest first) and expiring (soonest first), as the model's date rule decides. Only
    // as many as the list can show are loaded: the expiring query narrows by each term's window,
    // and the model's rule has the last word.
    // With $client (one client's page), each row is given it rather than reading it again.
    private static function subscriptionItems(User $user, \Closure $subscriptions, ?Client $client = null): array
    {
        $renewing = fn () => $subscriptions()->with($client ? ['branch:id,name', 'product:id,name'] : ['client:id,name', 'branch:id,name', 'product:id,name'])
            ->whereNotIn('status', ClientProductSubscription::MANUAL_STATUSES);

        $expired = $renewing()->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '<', today()))
            ->orderByDesc('end_date')->orderByDesc('id')->limit(self::ATTENTION_LIMIT)->get();

        $terms = array_keys(ClientProductSubscription::EXPIRING_WITHIN_DAYS);
        $expiring = $renewing()->whereDate('end_date', '>=', today())
            ->where(function ($q) use ($terms) {
                foreach (ClientProductSubscription::EXPIRING_WITHIN_DAYS as $term => $days) {
                    $q->orWhere(fn ($w) => $w->where('term', $term)->whereDate('end_date', '<=', today()->addDays($days)));
                }
                $q->orWhere(fn ($w) => $w->where(fn ($t) => $t->whereNull('term')->orWhereNotIn('term', $terms))
                    ->whereDate('end_date', '<=', today()->addDays(ClientProductSubscription::EXPIRING_WITHIN_DAYS_OTHERWISE)));
            })
            ->orderBy('end_date')->orderBy('id')->limit(self::ATTENTION_LIMIT)->get();

        return $expired->concat($expiring)
            ->when($client, fn ($rows) => $rows->each->setRelation('client', $client))
            ->filter(fn ($s) => in_array($s->calculated_status, ['expired', 'expiring'], true))
            ->map(fn ($s) => self::subscriptionItem($user, $s))->all();
    }

    // Critical, or past its response or resolution target.
    private static function isUrgent(Ticket $ticket): bool
    {
        return $ticket->priority === 'critical' || $ticket->isOverdue();
    }

    // Live-access requests whose work summary is still owed: the same rule as
    // AccessRequest::needsSummary(), as a query.
    public static function summariesOwed(): Builder
    {
        return AccessRequest::whereNotNull('started_at')->whereNull('work_performed')->whereIn('status', AccessRequest::ENDED_UNCLOSED);
    }

    private static function subscriptionItem(User $user, ClientProductSubscription $s): array
    {
        $expired = $s->calculated_status === 'expired';
        // A license with no product or no term leaves that word out, not a double space.
        $what = ucfirst(implode(' ', array_filter([$s->product?->name, $s->term, 'license'], fn ($part) => (string) $part !== '')));
        $days = $s->days_until_expiry;
        $canRenew = $user->can('subscriptions.edit');

        return self::item($expired ? 'subscription_expired' : 'subscription_expiring',
            $what . match (true) {
                ! $s->end_date => ' has no end date',
                $expired => ' ended ' . self::day($s->end_date),
                default => ' ends ' . self::day($s->end_date),
            },
            [
                'client' => $s->client?->name,
                $s->branch?->name,
                $s->price !== null ? Money::price($s->price) . (self::PER_TERM[$s->term] ?? '') : null,
                $expired ? null : match ($days) { 0 => 'ends today', 1 => '1 day left', default => "{$days} days left" },
            ],
            $canRenew ? route('licenses.edit', $s) : route('clients.show', $s->client_id) . '?tab=product-licenses',
            $canRenew ? 'Renew' : 'Open',
            // Latest expiry first (no end date last), then soonest to expire.
            $expired ? ($s->end_date ? -$s->end_date->getTimestamp() : PHP_INT_MAX) : $s->end_date->getTimestamp(),
        );
    }

    private static function contractItem(User $user, Contract $contract, float $amount): array
    {
        // overdueAmount() ran the schedule, so each instalment knows what is paid of it.
        $late = $contract->instalments->filter(fn ($i) => $i->status() === 'overdue');
        $since = $late->first()?->due_date;

        return self::item('contract_overdue',
            Money::format($amount, $contract->currency) . ' not paid',
            ["Contract {$contract->number}", 'client' => $contract->client?->name,
                $late->count() === 1 ? 'due ' . self::day($since) : $late->count() . ' instalments, the first due ' . self::day($since)],
            route('contracts.show', $contract),
            $user->can('payments.edit') ? 'Record payment' : 'Open',
            $since?->getTimestamp() ?? 0,
        );
    }

    private static function ticketItem(Ticket $ticket): array
    {
        $critical = $ticket->priority === 'critical';

        return self::item($critical ? 'ticket_critical' : 'ticket_past_target',
            $ticket->subject,
            ["Ticket {$ticket->number}", 'client' => $ticket->client?->name, implode(', ', array_filter([
                $critical ? null : strtolower($ticket->priorityLabel()),
                strtolower($ticket->statusLabel()),
                $ticket->assigned_user_id ? null : 'unassigned',
                $critical && $ticket->isOverdue() ? 'past target' : null,
            ]))],
            route('tickets.show', $ticket),
            'Open',
            $ticket->created_at?->getTimestamp() ?? 0,
        );
    }

    private static function backupItem(BackupTarget $target, string $health): array
    {
        return self::item('backup_' . $health,
            $target->name,
            ['client' => $target->client?->name, $target->last_success_at ? 'last good copy ' . self::day($target->last_success_at) : 'no good copy recorded'],
            route('backups.show', $target),
            'Open',
            $target->last_success_at?->getTimestamp() ?? 0,
        );
    }

    private static function leadItem(Lead $lead): array
    {
        $due = $lead->next_follow_up_on;

        return self::item('lead_follow_up',
            "Follow up with {$lead->company_name}",
            ['Lead', strtolower($lead->stageLabel()), $due->isToday() ? 'follow-up due today' : 'follow-up was due ' . self::day($due)],
            route('leads.show', $lead),
            'Open',
            $due->getTimestamp(),
        );
    }

    private static function accessItem(User $user, AccessRequest $access): array
    {
        return self::item('access_waiting',
            "Live access to {$access->client?->name} waiting for approval",
            ["Request {$access->number}", $access->environment, $access->requester ? "by {$access->requester->name}" : null, $access->created_at?->diffForHumans()],
            route('access.show', $access),
            $user->can('access.approve') ? 'Review' : 'Open',
            $access->created_at?->getTimestamp() ?? 0,
        );
    }

    // Oldest first; the technician who ran the session is the one who writes the summary.
    private static function summaryItem(User $user, AccessRequest $access): array
    {
        return self::item('access_summary',
            "Live access to {$access->client?->name} ended without a work summary",
            ["Request {$access->number}", $access->technician ? "technician {$access->technician->name}" : null, trim($access->statusLabel() . ' ' . $access->ended_at?->diffForHumans())],
            route('access.show', $access),
            $access->technician_user_id === $user->id ? 'Write summary' : 'Open',
            $access->ended_at?->getTimestamp() ?? 0,
        );
    }

    // $meta: the detail parts in order; the client's name, if any, under the key 'client', so the
    // client page can leave it out (a branch may have the same name, so it is not matched by text).
    private static function item(string $kind, string $title, array $meta, string $url, string $action, int $sort): array
    {
        [$severity, $label] = self::ATTENTION_KINDS[$kind];
        $meta = array_filter($meta, fn ($m) => $m !== null && $m !== '');

        return [
            'kind' => $kind, 'severity' => $severity, 'label' => $label, 'title' => $title,
            'meta' => implode(' · ', $meta),
            'meta_without_client' => implode(' · ', array_diff_key($meta, ['client' => true])),
            'url' => $url, 'action' => $action, 'sort' => $sort,
        ];
    }

    // "20 Nov" this year, "4 Mar 2027" otherwise.
    private static function day(?Carbon $date): string
    {
        return $date ? $date->format($date->year === today()->year ? 'j M' : 'j M Y') : '—';
    }
}
