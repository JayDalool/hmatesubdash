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
use App\Models\SubscriptionPlan;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the dashboard. Each block is only built for users who may see that area, so a
 * support user never gets commercial figures and sales never get technical ones.
 */
class Overview
{
    public static function for(User $user, ?int $productId = null): array
    {
        $blocks = ['products' => Product::orderBy('name')->get(['id', 'name']), 'product_id' => $productId];

        // Counted in SQL rather than by loading every subscription with its relations, which took
        // over a second with a few thousand subscriptions. Only the renewals shown are loaded.
        $subscriptions = fn () => ClientProductSubscription::query()->when($productId, fn ($q) => $q->where('product_id', $productId));
        [$byProduct, $byPlan] = self::countByProductAndPlan($subscriptions(), $blocks['products']->pluck('name', 'id'));
        $blocks['subscriptions'] = [
            'by_status' => self::countByStatus($subscriptions()),
            'by_product' => $byProduct,
            'by_plan' => array_slice($byPlan, 0, 8, true),
            'renewals' => $subscriptions()->with(['client', 'branch'])
                ->whereNotIn('status', ClientProductSubscription::MANUAL_STATUSES)
                ->whereDate('end_date', '>=', today())->whereDate('end_date', '<=', today()->addDays(30))
                ->orderBy('end_date')->orderBy('id')->limit(8)->get(),
        ];

        if ($user->can('commercial.view')) {
            $open = Contract::with(['instalments', 'payments'])->whereIn('status', ['draft', 'active'])->get();
            $overdue = $open->map(fn ($c) => ['amount' => $c->overdueAmount(), 'currency' => $c->currency]); // the schedule once per contract
            $blocks['commercial'] = [
                'open_contracts' => $open->count(),
                'value' => Money::byCurrency($open, fn ($c) => $c->value, fn ($c) => $c->currency),
                'balance' => Money::byCurrency($open, fn ($c) => $c->balance(), fn ($c) => $c->currency),
                'overdue' => Money::byCurrency($overdue, fn ($o) => $o['amount'], fn ($o) => $o['currency']),
                'overdue_contracts' => $overdue->filter(fn ($o) => $o['amount'] > 0)->count(),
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
                // Per currency: each lead keeps the currency it was entered in.
                'value' => Lead::open()->groupBy('currency')->selectRaw('currency, coalesce(sum(expected_value), 0) as value')
                    ->pluck('value', 'currency')->map(fn ($v) => (float) $v)->sortKeys()->all(),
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

    // Counts per calculated status. The status depends only on the stored status and the end
    // date, so rows are grouped on those and the model's own rule decides once per group.
    public static function countByStatus(Builder $subscriptions): array
    {
        $groups = $subscriptions->toBase()
            ->select('status', DB::raw('date(end_date) as end_day'), DB::raw('count(*) as subscriptions'))
            ->groupBy('status', DB::raw('date(end_date)'))->get();

        $counts = [];
        foreach ($groups as $group) {
            $status = (new ClientProductSubscription)->forceFill(['status' => $group->status, 'end_date' => $group->end_day])->calculated_status;
            $counts[$status] = ($counts[$status] ?? 0) + (int) $group->subscriptions;
        }

        return $counts;
    }

    // Labels as before ("No product", "Product · Plan"), most first; ties keep the order the
    // subscriptions were added in.
    private static function countByProductAndPlan(Builder $subscriptions, Collection $productNames): array
    {
        $planNames = SubscriptionPlan::pluck('name', 'id');
        $groups = $subscriptions->toBase()
            ->select('product_id', 'subscription_plan_id', DB::raw('count(*) as subscriptions'), DB::raw('min(id) as first_id'))
            ->groupBy('product_id', 'subscription_plan_id')->orderBy('first_id')->get();

        $byProduct = $byPlan = [];
        foreach ($groups as $group) {
            $product = $productNames[$group->product_id] ?? null;
            $plan = trim(($product ?? '') . ' · ' . ($planNames[$group->subscription_plan_id] ?? 'No plan'), ' ·');
            $byProduct[$product ?? 'No product'] = ($byProduct[$product ?? 'No product'] ?? 0) + (int) $group->subscriptions;
            $byPlan[$plan] = ($byPlan[$plan] ?? 0) + (int) $group->subscriptions;
        }
        arsort($byProduct);
        arsort($byPlan);

        return [$byProduct, $byPlan];
    }
}
