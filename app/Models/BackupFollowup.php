<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupFollowup extends Model
{
    protected $fillable = ['action', 'assigned_user_id', 'due_date', 'resolution_note', 'resolved_at', 'created_by_user_id'];

    protected $casts = [
        'due_date' => 'date',
        'resolved_at' => 'datetime',
    ];

    public function target()
    {
        return $this->belongsTo(BackupTarget::class, 'backup_target_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function isOverdue(): bool
    {
        return ! $this->resolved_at && $this->due_date && $this->due_date->lt(today());
    }
}
