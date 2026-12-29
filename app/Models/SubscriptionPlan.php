<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    use HasFactory;

    protected $fillable = ['product_id', 'name', 'price', 'features', 'duration_days'];

    protected $casts = [
        'features' => 'array', // optional: if you're storing features as JSON
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    // Not $plan->features: that is the JSON column. Read the linked features with features()->get().
    public function features()
    {
        return $this->belongsToMany(Feature::class, 'feature_subscription_plan')->withTimestamps();
    }




}
