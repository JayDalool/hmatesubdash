<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReminderLog extends Model
{
    protected $fillable = ['client_id', 'remindable_type', 'remindable_id', 'kind', 'end_date', 'recipients', 'sent_at'];

    protected $casts = [
        'recipients' => 'array',
        'end_date' => 'date',
        'sent_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function remindable()
    {
        return $this->morphTo();
    }
}
