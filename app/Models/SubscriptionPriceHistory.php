<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SubscriptionPriceHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'client_id',
        'branch_id',
        'client_product_subscription_id',
        'old_price',
        'new_price',
        'reason',
        'changed_by_user_id',
        'changed_at'
        ];

    public $timestamps = false;

    protected $casts = [
        'changed_at' => 'datetime',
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
