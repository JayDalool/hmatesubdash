<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SubscriptionHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'client_id',
        'branch_id',
        'plan_name',
        'old_price',
        'new_price',
        'discount_percent',
        'start_date',
        'end_date',
        'note',
        'changed_by_user_id',
        'changed_at',
    ];


    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
