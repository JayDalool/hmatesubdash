<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

// The only subscription model: one row per subscription a client holds to a product, either
// client-wide (branch_id empty) or for one branch. Price, discount and term are copied here at
// the time of sale, so later changes to the plan's price don't rewrite what was agreed.
class ClientProductSubscription extends Model
{
    use HasFactory;

    public const STATUS_LABELS = [
        'active' => 'Active',
        'expiring' => 'Expiring Soon',
        'expired' => 'Expired',
        'suspended' => 'Suspended',
        'cancelled' => 'Cancelled',
        'terminated' => 'Terminated',
        'none' => 'No subscription',
    ];

    // Set by a person; the date rule never overrides them.
    public const MANUAL_STATUSES = ['suspended', 'cancelled', 'terminated'];

    public const STATUS_BADGES = [
        'active' => 'bg-emerald-100 text-emerald-700',
        'expiring' => 'bg-amber-100 text-amber-700',
        'expired' => 'bg-rose-100 text-rose-700',
        'suspended' => 'bg-blue-100 text-blue-700',
        'cancelled' => 'bg-slate-200 text-slate-700',
        'terminated' => 'bg-slate-200 text-slate-700',
    ];

    protected $fillable = [
        'client_id',
        'branch_id',
        'product_id',
        'subscription_plan_id',
        'contract_id',
        'term',
        'license_key',
        'start_date',
        'end_date',
        'renewal_date',
        'status',
        'suspended_features',
        'price',
        'list_price',
        'discount_percent',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'renewal_date' => 'date',
        'price' => 'decimal:2',
        'list_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'suspended_features' => 'array',
    ];

    protected $appends = [
        'calculated_status',
        'days_until_expiry',
        'is_expired',
        'is_expiring_soon',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    // The subscription a client or branch screen shows, and the one its plan, price, renew and
    // suspend actions change. Those screens are about plans, so a subscription with a plan wins
    // over a plain license of another product. Among those, the one that runs the longest, so a
    // renewal entered as a new row takes over from the row it renews.
    public static function primaryOf(Collection $subscriptions): ?self
    {
        return $subscriptions
            ->sortByDesc(fn (self $s) => [$s->subscription_plan_id ? 1 : 0, $s->end_date?->toDateString() ?? '', $s->id])
            ->first();
    }

    // A client or branch with no subscription has nothing that expired: counting it as expired
    // put every new client and lead under "needs attention".
    public static function statusOf(?self $subscription): string
    {
        return $subscription?->calculated_status ?? 'none';
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? ucfirst($status);
    }

    public static function statusBadge(string $status): string
    {
        return self::STATUS_BADGES[$status] ?? 'bg-slate-100 text-slate-700';
    }

    public function getCalculatedStatusAttribute(): string
    {
        if (in_array($this->status, self::MANUAL_STATUSES, true)) {
            return $this->status;
        }

        if (!$this->end_date) {
            return 'expired';
        }

        $today = Carbon::today();

        if ($this->end_date->lt($today)) {
            return 'expired';
        }

        if ($today->diffInDays($this->end_date, false) <= 90) {
            return 'expiring';
        }

        return 'active';
    }

    public function getDaysUntilExpiryAttribute(): ?int
    {
        if (!$this->end_date) {
            return null;
        }

        return Carbon::today()->diffInDays($this->end_date, false);
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->calculated_status === 'expired';
    }

    public function getIsExpiringSoonAttribute(): bool
    {
        return $this->calculated_status === 'expiring';
    }
    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function logs()
    {
        // id breaks ties: changes saved in the same second keep the order they were made in.
        return $this->hasMany(ClientProductSubscriptionLog::class)
            ->latest()
            ->orderByDesc('id');
    }   
}
