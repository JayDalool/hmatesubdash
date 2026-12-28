<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'amount',
        'paid_at',
        'method',
        'client_id',
        'branch_id',
        'client_product_subscription_id',
    ];


    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function subscription()
    {
        return $this->belongsTo(ClientProductSubscription::class, 'client_product_subscription_id');
    }

}
