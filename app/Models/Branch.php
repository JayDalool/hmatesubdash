<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'client_id',
        'name',
        'location',
        'db_host',
        'db_name',
        'db_port',
        'db_username',
        'db_password',
        'subscription_plan_id',
        'subscription_start_date',
        'subscription_end_date',
        'price_per_month',
        'discount_percent',
        'term',
        'is_suspended',
        'renewal_date',
        'link',
    ];

    protected $casts = [
        'db_password' => 'encrypted',
        'subscription_start_date' => 'date',
        'subscription_end_date' => 'date',
        'renewal_date' => 'date',
        'price_per_month' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'is_suspended' => 'boolean',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function subscriptionPlan()
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function notes()
    {
        return $this->hasMany(Note::class);
    }

    public function subscriptionHistories()
    {
        return $this->hasMany(SubscriptionHistory::class)
            ->orderByDesc('changed_at')
            ->orderByDesc('id');
    }
}
