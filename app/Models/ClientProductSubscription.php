<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class ClientProductSubscription extends Model
{
    protected $fillable = [
        'client_id',
        'product_id',
        'license_key',
        'start_date',
        'end_date',
        'status',
        'price',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'price' => 'decimal:2',
    ];

    protected $appends = [
        'calculated_status',
        'days_until_expiry',
        'is_expired',
        'is_expiring_soon',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function getCalculatedStatusAttribute(): string
    {
        if ($this->status === 'suspended') {
            return 'suspended';
        }

        if (!$this->end_date) {
            return 'expired';
        }

        $today = Carbon::today();

        if ($this->end_date->lt($today)) {
            return 'expired';
        }

        if ($today->diffInDays($this->end_date, false) <= 90) {
            return 'expiring';
        }

        return 'active';
    }

    public function getDaysUntilExpiryAttribute(): ?int
    {
        if (!$this->end_date) {
            return null;
        }

        return Carbon::today()->diffInDays($this->end_date, false);
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->calculated_status === 'expired';
    }

    public function getIsExpiringSoonAttribute(): bool
    {
        return $this->calculated_status === 'expiring';
    }
    public function logs()
    {
        return $this->hasMany(ClientProductSubscriptionLog::class)
            ->latest();
    }   
}
