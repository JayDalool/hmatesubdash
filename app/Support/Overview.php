<?php

namespace App\Support;

use App\Models\AccessRequest;
use App\Models\BackupFollowup;
use App\Models\BackupTarget;
use App\Models\ClientProductSubscription;
use App\Models\Contract;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;

/**
 * Figures for the dashboard. Each block is only built for users who may see that area, so a
 * support user never gets commercial figures and sales never get technical ones.
 */
class Overview
{
    public static function for(User $user, ?int $productId = null): array
    {
        $blocks = ['products' => Product::orderBy('name')->get(['id', 'name']), 'product_id' => $productId];

        $subscriptions = ClientProductSubscription::with(['client', 'product', 'plan', 'branch'])
            ->when($productId, fn ($q) => $q->where('product_id', $productId))->get();
        $blocks['subscriptions'] = [
            'by_status' => $subscriptions->countBy('calculated_status')->all(),
            'by_product' => $subscriptions->groupBy(fn ($s) => $s->product?->name ?? 'No product')->map->count()->sortDesc()->all(),
            'by_plan' => $subscriptions->groupBy(fn ($s) => trim(($s->product?->name ?? '') . ' · ' . ($s->plan?->name ?? 'No plan'), ' ·'))->map->count()->sortDesc()->take(8)->all(),
            'renewals' => $subscriptions
                ->filter(fn ($s) => ! in_array($s->status, ClientProductSubscription::MANUAL_STATUSES, true)
                    && $s->end_date && $s->end_date->between(today(), today()->addDays(30)))
                ->sortBy('end_date')->take(8)->values(),
        ];

        if ($user->can('commercial.view')) {
            $open = Contract::with(['instalments', 'payments'])->whereIn('status', ['draft', 'active'])->get();
            $blocks['commercial'] = [
                'open_contracts' => $open->count(),
                'value' => Money::byCurrency($open, fn ($c) => $c->value, fn ($c) => $c->currency),
                'balance' => Money::byCurrency($open, fn ($c) => $c->balance(), fn ($c) => $c->currency),
                'overdue' => Money::byCurrency($open, fn ($c) => $c->overdueAmount(), fn ($c) => $c->currency),
                'overdue_contracts' => $open->filter(fn ($c) => $c->overdueAmount() > 0)->count(),
            ];
        }

        if ($user->can('payments.view')) {
            // Per currency, like the contracts card: a payment is in its contract's currency, or the
            // Settings currency when it has no contract.
            $received = fn ($from, $to) => Money::byCurrency(
                Payment::with('contract:id,currency')->whereBetween('paid_at', [$from, $to])->get(['id', 'amount', 'contract_id']),
                fn ($p) => $p->amount,
                fn ($p) => $p->contract?->currency ?? Settings::currency(),
            );
            $blocks['payments'] = [
                'this_month' => $received(today()->startOfMonth(), today()->endOfMonth()),
                'last_month' => $received(today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()),
            ];
        }

        if ($user->can('tickets.view')) {
            $open = Ticket::whereIn('status', Ticket::OPEN_STATUSES)->get();
            $blocks['tickets'] = [
                'open' => $open->count(),
                'unassigned' => $open->whereNull('assigned_user_id')->count(),
                'mine' => $open->where('assigned_user_id', $user->id)->count(),
                'overdue' => $open->filter->isOverdue()->count(),
                'critical' => $open->where('priority', 'critical')->count(),
            ];
        }

        if ($user->can('backups.view')) {
            $targets = BackupTarget::all();
            $blocks['backups'] = [
                'tracked' => $targets->count(),
                'at_risk' => $targets->filter->atRisk()->count(),
                'overdue_followups' => BackupFollowup::whereNull('resolved_at')->whereDate('due_date', '<', today())->count(),
            ];
        }

        if ($user->can('leads.view')) {
            $blocks['leads'] = [
                'open' => Lead::open()->count(),
                'value' => (float) Lead::open()->sum('expected_value'),
                'due' => Lead::open()->whereDate('next_follow_up_on', '<=', today())->count(),
                'won_this_month' => Lead::where('stage', 'won')->where('won_at', '>=', today()->startOfMonth())->count(),
            ];
        }

        if ($user->can('access.view')) {
            $blocks['access'] = [
                'pending' => AccessRequest::where('status', 'pending')->count(),
                'live' => AccessRequest::whereIn('status', AccessRequest::LIVE)->where('expires_at', '>', now())->count(),
                'summaries_owed' => AccessRequest::whereNotNull('started_at')->whereNull('work_performed')->count(),
            ];
        }

        return $blocks;
    }
}
