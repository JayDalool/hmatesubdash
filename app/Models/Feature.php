<?php


namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Feature extends Model
{
    protected $fillable = ['product_id', 'name', 'description'];

    // The pivot is feature_subscription_plan (2025_07_24_182304), as SubscriptionPlan::features() uses.
    public function plans()
    {
        return $this->belongsToMany(SubscriptionPlan::class, 'feature_subscription_plan')->withTimestamps();
    }

    public function subscriptionPlans()
    {
        return $this->plans();
    }


}
