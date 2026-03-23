<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientProductSubscription extends Model
{
    protected $fillable = [
        'client_id',
        'product_id',
        'license_key',
        'start_date',
        'end_date',
        'status',
        'price',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'price' => 'decimal:2',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
