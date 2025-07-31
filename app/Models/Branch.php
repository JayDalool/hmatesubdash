<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'location',
        'db_host',
        'db_name',
        'db_port',
        'db_username',
        'db_password',
        'subscription_plan_id',
        'subscription_start_date',
        'subscription_end_date',
        'price_per_month',
        'discount_percent',
        'term',
        'is_suspended',
        'renewal_date',
        'link',
    ];





    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }


    public function subscriptionPlan()
    {
        return $this->belongsTo(\App\Models\SubscriptionPlan::class);
    }
    public function notes()
    {
        return $this->hasMany(Note::class);
    }
    public function subscriptionHistories()
    {
        return $this->hasMany(\App\Models\SubscriptionHistory::class);
    }


}
