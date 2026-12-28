<?php

namespace App\Models;

use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    public const CLOSED = ['won', 'lost'];

    public const BADGES = [
        'new' => 'bg-sky-100 text-sky-700',
        'contacted' => 'bg-indigo-100 text-indigo-700',
        'negotiation' => 'bg-violet-100 text-violet-700',
        'follow_up' => 'bg-amber-100 text-amber-800',
        'won' => 'bg-emerald-100 text-emerald-700',
        'lost' => 'bg-slate-200 text-slate-700',
    ];

    protected $fillable = [
        'company_name', 'contact_name', 'email', 'phone', 'location', 'source', 'product_id', 'subscription_plan_id',
        'branches_count', 'expected_value', 'owner_user_id', 'next_follow_up_on', 'notes',
    ];

    protected $casts = [
        'expected_value' => 'decimal:2',
        'next_follow_up_on' => 'date',
        'converted_at' => 'datetime',
        'won_at' => 'datetime',
    ];

    // The expected value is in the currency of the day the lead was added; a later change of the
    // currency setting must not relabel it.
    protected static function booted(): void
    {
        static::creating(function (Lead $lead) {
            $lead->currency ??= Settings::currency();
        });
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function activities()
    {
        return $this->hasMany(LeadActivity::class)->latest()->latest('id');
    }

    public function scopeOpen($query)
    {
        return $query->whereNotIn('stage', self::CLOSED);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->stage, self::CLOSED, true);
    }

    public function isFollowUpDue(): bool
    {
        return $this->isOpen() && $this->next_follow_up_on && $this->next_follow_up_on->lte(today());
    }

    public function stageLabel(): string
    {
        return config("leads.stages.{$this->stage}", ucfirst($this->stage));
    }

    public function stageBadge(): string
    {
        return self::BADGES[$this->stage] ?? 'bg-slate-100 text-slate-700';
    }
}
