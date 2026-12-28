<?php


namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Feature extends Model
{
    protected $fillable = ['product_id', 'name', 'description'];

    public function plans()
    {
        return $this->belongsToMany(SubscriptionPlan::class, 'feature_plan');
    }

    public function subscriptionPlans()
    {
        return $this->belongsToMany(SubscriptionPlan::class, 'feature_plan');
    }


}
