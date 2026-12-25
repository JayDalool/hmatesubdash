<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\ClientProductSubscription;

class Client extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'subscription_plan_id',
        'location',
        'db_host',
        'db_port',
        'db_name',
        'db_username',
        'db_password',
        'subscription_start_date',
        'subscription_end_date',
        'renewal_date',
        'price_per_month',
        'amount_paid',
        'status',
        'suspended_features',
        'is_suspended',
        'discount_percent',
        'term',
        'link',
    ];

    protected $casts = [
        'db_password' => 'encrypted',
        'subscription_start_date' => 'date',
        'subscription_end_date' => 'date',
        'renewal_date' => 'date',
        'price_per_month' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'discount_percent' => 'decimal:2',
        'is_suspended' => 'boolean',
        'suspended_features' => 'array',
    ];

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function notes()
    {
        return $this->hasMany(Note::class);
    }

    public function branches()
    {
        return $this->hasMany(Branch::class);
    }

    public function subscriptionHistories()
    {
        return $this->hasMany(SubscriptionHistory::class)
            ->orderByDesc('changed_at')
            ->orderByDesc('id');
    }

    public function subscriptionPlan()
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function productSubscriptions()
    {
        return $this->hasMany(ClientProductSubscription::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'client_product_subscriptions')
            ->withPivot(['license_key', 'start_date', 'end_date', 'status', 'price', 'notes'])
            ->withTimestamps();
    }
    public function productSubscriptionLogs()
    {
        return $this->hasMany(ClientProductSubscriptionLog::class)->latest();
    }
}
