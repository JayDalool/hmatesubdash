<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\ClientProductSubscription;
use App\Models\ClientProductSubscriptionLog;

class Product extends Model
{
    protected $fillable = [
        'name',
        'code',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function plans()
    {
        return $this->hasMany(SubscriptionPlan::class);
    }

    public function clientSubscriptions()
    {
        return $this->hasMany(ClientProductSubscription::class);
    }

    public function clients()
    {
        return $this->belongsToMany(Client::class, 'client_product_subscriptions')
            ->withPivot(['license_key', 'start_date', 'end_date', 'status', 'price', 'notes'])
            ->withTimestamps();
    }

    public function subscriptionLogs()
    {
        return $this->hasMany(ClientProductSubscriptionLog::class)->latest();
    }
}
