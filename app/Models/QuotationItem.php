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

    // Accepting writes listPrice() and pricePerTerm() to the line's subscription
    // (client_product_subscriptions.list_price and price, decimal(10,2)).
    public const MAX_PRICE_PER_TERM = 99999999.99;

    // Price of one term before discount, for the quantity quoted.
    public function listPrice(): float
    {
        return round((float) $this->unit_price * $this->quantity, 2);
    }

    // Price of one term after discount, for the quantity quoted.
    public function pricePerTerm(): float
    {
        return round((float) $this->unit_price * $this->quantity * (1 - (float) $this->discount_percent / 100), 2);
    }

    // More than its subscription can be priced at, before or after discount.
    public function isOverLimit(): bool
    {
        return max($this->listPrice(), $this->pricePerTerm()) > self::MAX_PRICE_PER_TERM;
    }

    // $line is the line's place in the quotation, from 1, as the form names it.
    public static function overLimitMessage(int $line): string
    {
        return "Line {$line}: price per term × quantity comes to more than "
            . number_format(self::MAX_PRICE_PER_TERM, 2) . ', the most a subscription can be priced at.';
    }

    public function total(): float
    {
        return round($this->pricePerTerm() * $this->periods, 2);
    }
}
