<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPlan extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'price', 'features', 'duration_days'];

    protected $casts = [
        'features' => 'array', // optional: if you're storing features as JSON
    ];

    public function features()
    {
        return $this->belongsToMany(Feature::class);
    }




}
