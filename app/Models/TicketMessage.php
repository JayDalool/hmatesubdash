<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketMessage extends Model
{
    protected $fillable = ['author_type', 'user_id', 'author_name', 'body', 'is_internal', 'external_id'];

    protected $casts = [
        'is_internal' => 'boolean',
    ];

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable')->oldest();
    }

    public function authorLabel(): string
    {
        return $this->user?->name ?? $this->author_name ?? ucfirst($this->author_type);
    }
}
