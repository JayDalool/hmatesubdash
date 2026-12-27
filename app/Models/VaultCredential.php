<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A stored password or key. The secret is encrypted, hidden from arrays and JSON, and read only
// through VaultController::reveal, which logs every read.
class VaultCredential extends Model
{
    public const KINDS = [
        'server' => 'Server login',
        'database' => 'Database',
        'admin_account' => 'Admin account',
        'api_key' => 'API key / token',
        'other' => 'Other',
    ];

    protected $fillable = ['client_id', 'branch_id', 'installation_id', 'label', 'kind', 'username', 'host', 'notes'];

    protected $hidden = ['secret'];

    protected $casts = [
        'secret' => 'encrypted',
        'secret_changed_at' => 'datetime',
        'last_revealed_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function installation()
    {
        return $this->belongsTo(Installation::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }
}
