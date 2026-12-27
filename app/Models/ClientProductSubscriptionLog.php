<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClientProductSubscriptionLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'client_product_subscription_id',
        'client_id',
        'product_id',
        'changed_by_user_id',
        'action',
        'effective_date',
        'old_values',
        'new_values',
        'note',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function subscription()
    {
        return $this->belongsTo(ClientProductSubscription::class, 'client_product_subscription_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
