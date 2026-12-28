<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuotationItem extends Model
{
    protected $fillable = [
        'product_id', 'subscription_plan_id', 'branch_id', 'description',
        'term', 'periods', 'quantity', 'unit_price', 'discount_percent',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'discount_percent' => 'decimal:2',
    ];

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    // Price of one term after discount, for the quantity quoted.
    public function pricePerTerm(): float
    {
        return round((float) $this->unit_price * $this->quantity * (1 - (float) $this->discount_percent / 100), 2);
    }

    public function total(): float
    {
        return round($this->pricePerTerm() * $this->periods, 2);
    }
}
