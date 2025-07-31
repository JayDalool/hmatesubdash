<?php
use App\Models\SubscriptionPlan;

Route::get('/plan-features/{plan}', function (SubscriptionPlan $plan) {
    return response()->json([
        'features' => $plan->features()->select('id', 'name', 'description')->get()
    ]);
});
