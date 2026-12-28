<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookDelivery extends Model
{
    protected $fillable = ['installation_id', 'ticket_id', 'event', 'payload', 'status', 'next_attempt_at'];

    protected $casts = [
        'payload' => 'array',
        'next_attempt_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function installation()
    {
        return $this->belongsTo(Installation::class);
    }

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }
}
