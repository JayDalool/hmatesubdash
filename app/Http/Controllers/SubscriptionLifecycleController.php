<?php

namespace App\Http\Controllers;

use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;
use App\Models\SubscriptionPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/*
 * Upgrade, downgrade, renew, suspend, reactivate, cancel and terminate, each with an effective
 * date, a reason and the person who did it, written to client_product_subscription_logs.
 *
 * Changes apply when saved; nothing is applied later by itself. So a plan change, renewal,
 * suspension or reactivation cannot be dated after today: staff record it on the day it happens.
 * A renewal adds one term to the end date and keeps the agreed price (see renewedEnd()).
 * Cancelled means the subscription runs to its end date and is not renewed. Terminated means
 * it ends on the effective date, or on its current end date if that is sooner; that becomes the
 * end date. If that date is after today, it is not renewed and runs until then: an active one
 * is saved as cancelled, and a suspended or cancelled one keeps its status.
 */
class SubscriptionLifecycleController extends Controller
{
    public const ACTIONS = [
        'change_plan' => 'Change plan (upgrade / downgrade)',
        'renew' => 'Renew (one more term)',
        'suspend' => 'Suspend',
        'reactivate' => 'Reactivate',
        'cancel' => 'Cancel (no renewal)',
        'terminate' => 'Terminate (end on the date)',
    ];

    // Dated after today, these would be applied early: they take effect when saved.
    private const NOT_AHEAD = ['change_plan', 'renew', 'suspend', 'reactivate'];

    private const DONE = [
        'upgrade' => 'upgraded',
        'downgrade' => 'downgraded',
        'renew' => 'renewed',
        'suspend' => 'suspended',
        'reactivate' => 'reactivated',
        'cancel' => 'cancelled',
        'terminate' => 'terminated',
    ];

    public function store(Request $request, ClientProductSubscription $license)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(self::ACTIONS))],
            'effective_date' => ['required', 'date', Rule::when(in_array($request->input('action'), self::NOT_AHEAD, true), 'before_or_equal:today')],
            'reason' => 'nullable|required_unless:action,reactivate,change_plan,renew|string|max:1000',
            // Named apart from the license edit form on the same page (subscription_plan_id, price):
            // a refused change flashes its input, and the edit form would refill from it.
            'new_plan_id' => [
                'nullable', 'required_if:action,change_plan', 'integer',
                Rule::exists('subscription_plans', 'id')->where('product_id', $license->product_id),
            ],
            'new_price' => 'nullable|numeric|min:0|max:99999999.99', // the license price, decimal(10,2)
        ], [
            'reason.required_unless' => 'Give a reason for this change.',
            'new_plan_id.required_if' => 'Choose the new plan.',
            'new_plan_id.exists' => 'The new plan must belong to the same product.',
            'effective_date.before_or_equal' => 'This change takes effect when saved, so its date cannot be after today. Record it on the day it happens.',
        ]);

        $effective = Carbon::parse($data['effective_date']);
        $error = $this->refusal($license, $data);
        if ($error) {
            return back()->withErrors(['action' => $error])->withInput();
        }

        $before = $this->snapshot($license);

        $action = DB::transaction(function () use ($license, $data, $effective, $before, $request) {
            $action = $this->apply($license, $data, $effective);
            $license->save();

            ClientProductSubscriptionLog::create([
                'client_product_subscription_id' => $license->id,
                'client_id' => $license->client_id,
                'product_id' => $license->product_id,
                'changed_by_user_id' => $request->user()->id,
                'action' => $action,
                'effective_date' => $effective,
                'old_values' => $before,
                'new_values' => $this->snapshot($license),
                'note' => $data['reason'] ?? null,
            ]);

            return $action;
        });

        activity('subscription')
            ->causedBy($request->user())
            ->performedOn($license)
            ->withProperties(['action' => $action, 'effective_date' => $effective->toDateString(), 'reason' => $data['reason'] ?? null])
            ->log('Subscription ' . self::DONE[$action]);

        if ($action === 'terminate' && $license->status !== 'terminated') {
            // Dated later: say what was saved. The end date can be earlier than the effective
            // date, when the subscription already ended sooner.
            return back()->with('success', 'Subscription ends on ' . $license->end_date->toDateString() . ' and is not renewed. Until then it shows as '
                . ClientProductSubscription::statusLabel($license->status) . '.');
        }

        if ($action === 'renew') {
            // Renewing from an end date long past can still leave it behind today: say so.
            return back()->with('success', 'Subscription renewed to ' . $license->end_date->toDateString() . '.'
                . ($license->end_date->lt(today()) ? ' That date has passed, so it still shows as '
                    . ClientProductSubscription::statusLabel($license->status) . '. Renew again to bring it up to date.' : ''));
        }

        return back()->with('success', 'Subscription ' . self::DONE[$action] . '.');
    }

    /*
     * One term on from the end date. After a short month the day goes back to the start date's
     * day where the month has it, so a subscription started on the 31st runs to Feb 28, Mar 31,
     * Apr 30, May 31. Only an end date on the last day of its month is moved, and only to a later
     * day: one set by hand on another day keeps that day until it lands on a month's last day.
     */
    public static function renewedEnd(ClientProductSubscription $license): Carbon
    {
        $end = $license->end_date->copy();
        $next = $license->term === 'annual' ? $end->copy()->addYearNoOverflow() : $end->copy()->addMonthNoOverflow();
        $day = $license->start_date?->day;

        if ($day && $end->day === $end->daysInMonth && $day > $end->day) {
            $next->day(min($day, $next->daysInMonth));
        }

        return $next;
    }

    private function refusal(ClientProductSubscription $license, array $data): ?string
    {
        return match ($data['action']) {
            'suspend' => $license->status === 'suspended' ? 'This subscription is already suspended.' : null,
            'reactivate' => in_array($license->status, ClientProductSubscription::MANUAL_STATUSES, true)
                ? null : 'Only a suspended, cancelled or terminated subscription can be reactivated.',
            'cancel', 'terminate' => $license->status === 'terminated' ? 'This subscription is already terminated.' : null,
            'renew' => match (true) {
                $license->status === 'terminated' => 'This subscription is terminated. Reactivate it first if it continues.',
                ! $license->end_date => 'This subscription has no end date to renew from. Set its end date instead.',
                ! in_array($license->term, ['monthly', 'annual'], true) => 'This subscription has no term (monthly or annual), so a renewal cannot tell how long to add. Change its end date instead.',
                default => null,
            },
            'change_plan' => (int) $data['new_plan_id'] === (int) $license->subscription_plan_id ? 'That is already the current plan.' : null,
        };
    }

    // Returns the action name recorded in the log.
    private function apply(ClientProductSubscription $license, array $data, Carbon $effective): string
    {
        switch ($data['action']) {
            case 'change_plan':
                $plan = SubscriptionPlan::findOrFail($data['new_plan_id']);
                $oldList = (float) $license->list_price;
                $list = round((float) $plan->price * ($license->term === 'annual' ? 12 : 1), 2);

                $license->subscription_plan_id = $plan->id;
                $license->list_price = $list;
                $license->price = $data['new_price'] ?? round($list * (1 - (float) $license->discount_percent / 100), 2);

                return $list >= $oldList ? 'upgrade' : 'downgrade';

            case 'renew':
                $license->end_date = self::renewedEnd($license);
                // Renewed after all, so a cancellation ("not renewed") no longer holds; the date
                // rule decides active, expiring or expired. A suspension stays until reactivated.
                if ($license->status !== 'suspended') {
                    $license->status = 'active';
                    $license->status = $license->calculated_status;
                }

                return 'renew';

            case 'suspend':
                $license->status = 'suspended';

                return 'suspend';

            case 'reactivate':
                $license->status = 'active';
                $license->status = $license->calculated_status; // the date rule decides active/expiring/expired

                return 'reactivate';

            case 'cancel':
                $license->status = 'cancelled';

                return 'cancel';

            case 'terminate':
                if (! $license->end_date || $license->end_date->gt($effective)) {
                    $license->end_date = $effective;
                }
                // Decided on the end date saved, not the date entered: a subscription that already
                // ended is terminated now, whatever later date was typed.
                if ($license->end_date->lte(today())) {
                    $license->status = 'terminated';

                    return 'terminate';
                }
                // Ending later: until then an active one runs and is not renewed, which is what
                // cancelled means. A suspended (or already cancelled) one keeps its status.
                // Nothing changes it to terminated on the day, so it keeps that label.
                if (! in_array($license->status, ClientProductSubscription::MANUAL_STATUSES, true)) {
                    $license->status = 'cancelled';
                }

                return 'terminate';
        }
    }

    private function snapshot(ClientProductSubscription $license): array
    {
        return [
            'status' => $license->status,
            'subscription_plan_id' => $license->subscription_plan_id,
            'list_price' => $license->list_price,
            'price' => $license->price,
            'end_date' => $license->end_date?->toDateString(),
        ];
    }
}
