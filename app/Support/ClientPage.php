<?php

namespace App\Support;

use App\Models\AccessRequest;
use App\Models\BackupTarget;
use App\Models\Client;
use App\Models\ClientProductSubscription;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What the client page shows. As on the dashboard, each area is only loaded for users who may see
 * it: a block missing from the array means the page has no section for it.
 */
class ClientPage
{
    public const TABS = [
        'overview' => 'Overview',
        'licenses' => 'Licenses',
        'money' => 'Contracts & payments',
        'support' => 'Support',
        'people' => 'Contacts & branches',
        'notes' => 'Notes',
    ];

    // Tab names from before the redesign. Redirects (session('tab')) and links (?tab=) still use
    // them, so they open the tab that now holds that section.
    public const OLD_TABS = [
        'info' => 'overview',
        'product-licenses' => 'licenses', 'subscription' => 'licenses', 'subscription-history' => 'licenses',
        'payments' => 'money', 'commercial' => 'money',
        'db' => 'support',
        'branches' => 'people', 'contacts' => 'people',
        'comments' => 'notes',
    ];

    public const TICKETS_SHOWN = 10;

    public const RECENT_ACCESS_SHOWN = 5;

    public const ACTIVITY_SHOWN = 6;

    // Worst first.
    public const BACKUP_HEALTH_ORDER = ['failed', 'outdated', 'not_configured', 'unknown', 'ok'];

    public static function for(Client $client, User $user): array
    {
        $client->load([
            'clientSubscriptions',
            'productSubscriptions.product', 'productSubscriptions.branch', 'productSubscriptions.plan', 'productSubscriptions.logs.user',
            'branches.subscriptions', 'branches.subscriptionHistories.user',
            'subscriptionHistories.user',
            'contacts',
            'notes' => fn ($q) => $q->latest()->orderByDesc('id'),
            'notes.user',
        ]);

        $page = [
            'attention' => Overview::attentionFor($user, $client),
            'activity' => null,
            'licenses' => self::licenses($client),
        ];

        if ($user->can('payments.view')) {
            $page['payments'] = self::payments($client);
        }
        if ($user->can('commercial.view')) {
            $page['commercial'] = self::commercial($client);
        }
        if ($user->can('tickets.view')) {
            $page['tickets'] = self::tickets($client);
        }
        if ($user->can('installations.manage')) {
            $page['installations'] = $client->installations;
        }
        if ($user->can('backups.view')) {
            $page['backups'] = self::backups($client);
        }
        if ($user->can('access.view')) {
            $page['access'] = self::access($client);
        }
        // Last: the timeline uses the payments, contracts and quotations loaded above.
        $page['activity'] = ClientTimeline::for($client, $user, null, self::ACTIVITY_SHOWN);
        $page['tabs'] = self::tabs($client, $user, $page);

        return $page;
    }

    // The tab to open: the first requested name (the address, then the session) that is one of
    // this user's tabs, old names included; otherwise the overview.
    public static function tab(array $tabs, mixed ...$requested): string
    {
        foreach ($requested as $name) {
            $name = is_string($name) ? (self::OLD_TABS[$name] ?? $name) : null;
            if ($name !== null && array_key_exists($name, $tabs)) {
                return $name;
            }
        }

        return 'overview';
    }

    // The tabs this user has, each with the count shown beside it (null: none).
    private static function tabs(Client $client, User $user, array $page): array
    {
        $tabs = ['overview' => null, 'licenses' => (string) $page['licenses']['rows']->count()];

        if (isset($page['payments']) || isset($page['commercial'])) {
            $records = (isset($page['payments']) ? $page['payments']['rows']->count() : 0)
                + (isset($page['commercial']) ? $client->contracts->count() + $client->quotations->count() : 0);
            $tabs['money'] = (string) $records;
        }

        $support = collect(['tickets.view', 'installations.manage', 'backups.view', 'access.view', 'credentials.view'])
            ->contains(fn ($permission) => $user->can($permission));
        if ($support) {
            $tabs['support'] = ($page['tickets']['open'] ?? 0) ? $page['tickets']['open'] . ' open' : null;
        }

        $tabs['people'] = (string) ($client->contacts->count() + $client->branches->count());
        $tabs['notes'] = (string) $client->notes->count();

        return $tabs;
    }

    private static function licenses(Client $client): array
    {
        // Whole-client licenses first, then each branch's.
        $rows = $client->productSubscriptions
            ->sortBy(fn (ClientProductSubscription $s) => [$s->branch_id ? 1 : 0, $s->branch?->name ?? '', $s->product?->name ?? '', $s->id])
            ->values();
        $byStatus = $rows->countBy(fn (ClientProductSubscription $s) => $s->calculated_status);

        return [
            'rows' => $rows,
            'active' => $byStatus->get('active', 0),
            'expiring' => $byStatus->get('expiring', 0),
            'expired' => $byStatus->get('expired', 0),
            'next' => self::nextRenewal($rows),
        ];
    }

    // The license that renews soonest: still running out to an end date today or later. Suspended,
    // cancelled and terminated licenses are not renewing. The clients list uses the same rule.
    public static function nextRenewal(Collection $licenses): ?ClientProductSubscription
    {
        return $licenses->reject(fn ($s) => in_array($s->status, ClientProductSubscription::MANUAL_STATUSES, true))
            ->filter(fn ($s) => $s->end_date && $s->end_date->gte(today()))
            ->sortBy(fn ($s) => [$s->end_date->toDateString(), $s->id])
            ->first();
    }

    private static function payments(Client $client): array
    {
        $client->loadMissing(['payments.contract', 'payments.attachments', 'payments.branch']);

        // A payment's license is one of this client's, already loaded with its product and plan.
        $licenses = $client->productSubscriptions->keyBy('id');
        $rows = $client->payments
            ->each(fn ($p) => $p->setRelation('subscription', $licenses->get($p->client_product_subscription_id)))
            ->sortByDesc(fn ($p) => [$p->paid_at?->toDateString() ?? '', $p->id])
            ->values();

        return [
            'rows' => $rows,
            'year' => Money::byCurrency($rows->filter(fn ($p) => $p->paid_at?->year === today()->year), fn ($p) => $p->amount, fn ($p) => Money::paymentCurrency($p)),
        ];
    }

    private static function commercial(Client $client): array
    {
        $client->loadMissing(['contracts.instalments', 'contracts.payments', 'quotations.items', 'attachments.uploadedBy']);
        $open = $client->contracts->filter->isOpen();

        return [
            'balance' => array_filter(Money::byCurrency($open, fn ($c) => $c->balance(), fn ($c) => $c->currency), fn ($v) => $v > 0),
            'overdue' => array_filter(Money::byCurrency($open, fn ($c) => $c->overdueAmount(), fn ($c) => $c->currency), fn ($v) => $v > 0),
        ];
    }

    // Open tickets first, then the latest closed ones, at most TICKETS_SHOWN.
    private static function tickets(Client $client): array
    {
        $open = Ticket::where('client_id', $client->id)->whereIn('status', Ticket::OPEN_STATUSES)->latest('id')->get();
        $room = self::TICKETS_SHOWN - $open->count();
        $closed = $room > 0
            ? Ticket::where('client_id', $client->id)->whereNotIn('status', Ticket::OPEN_STATUSES)->latest('id')->limit($room)->get()
            : collect();

        return [
            // Assignees for the rows shown, in one query.
            'rows' => $open->take(self::TICKETS_SHOWN)->concat($closed)->load('assignee:id,name'),
            'open' => $open->count(),
            'critical' => $open->where('priority', 'critical')->count(),
            'overdue' => $open->filter->isOverdue()->count(),
            'total' => Ticket::where('client_id', $client->id)->count(),
        ];
    }

    private static function backups(Client $client): array
    {
        $targets = $client->backupTargets->map(fn (BackupTarget $t) => ['target' => $t, 'health' => $t->health()]);
        $order = array_flip(self::BACKUP_HEALTH_ORDER);

        return [
            'targets' => $targets->sortBy(fn ($row) => [$order[$row['health']], $row['target']->name])->values(),
            'worst' => $targets->sortBy(fn ($row) => $order[$row['health']])->first()['health'] ?? null,
            'last_success' => $client->backupTargets->max('last_success_at'),
        ];
    }

    // Requests that need someone (in session or approved, waiting for approval, summary owed),
    // then the latest others.
    private static function access(Client $client): array
    {
        $open = AccessRequest::where('client_id', $client->id)->whereIn('status', ['pending', ...AccessRequest::LIVE])->get();
        $owed = Overview::summariesOwed()->where('client_id', $client->id)->get();

        $live = $open->filter->isLive();
        $waiting = $open->where('status', 'pending');
        $current = $live->concat($waiting)->concat($owed)->sortByDesc(fn ($a) => [$a->created_at?->getTimestamp() ?? 0, $a->id]);
        $recent = AccessRequest::where('client_id', $client->id)->whereNotIn('id', $current->pluck('id'))
            ->latest()->orderByDesc('id')->limit(self::RECENT_ACCESS_SHOWN)->get();
        // Technicians and requesters for all three lists in one query each.
        $open->concat($owed)->concat($recent)->load(['technician:id,name', 'requester:id,name']);

        return [
            // In session first, then approved, waiting and owed; the rest newest first.
            'rows' => $current->sortBy(fn ($a) => match (true) {
                $a->status === 'active' => 0,
                $a->status === 'approved' => 1,
                $a->status === 'pending' => 2,
                default => 3,
            })->values()->concat($recent),
            'in_session' => $live->where('status', 'active')->count(),
            'approved' => $live->where('status', 'approved')->count(),
            'waiting' => $waiting->count(),
            'owed' => $owed->count(),
        ];
    }
}
