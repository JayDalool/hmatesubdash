<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupCheck extends Model
{
    protected $fillable = ['status', 'checked_at', 'last_success_at', 'source', 'user_id', 'note'];

    protected $casts = [
        'checked_at' => 'datetime',
        'last_success_at' => 'datetime',
    ];

    public function target()
    {
        return $this->belongsTo(BackupTarget::class, 'backup_target_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
