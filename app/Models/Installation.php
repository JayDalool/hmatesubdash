<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Installation extends Model
{
    public const PROFILE_FIELDS = [
        'environment', 'hosting', 'server_name', 'operating_system', 'cpu', 'ram_gb', 'disk_gb',
        'app_version', 'database_engine', 'tailscale_name', 'tunnel_hostname', 'technical_notes',
    ];

    protected $fillable = [
        'client_id', 'branch_id', 'product_id', 'name', 'instance_id', 'webhook_url', 'status', 'notes',
        'environment', 'hosting', 'server_name', 'operating_system', 'cpu', 'ram_gb', 'disk_gb',
        'app_version', 'database_engine', 'tailscale_name', 'tunnel_hostname', 'technical_notes',
    ];

    protected $hidden = ['api_key_hash', 'webhook_secret'];

    protected $casts = [
        'webhook_secret' => 'encrypted',
        'last_seen_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function credentials()
    {
        return $this->hasMany(VaultCredential::class)->orderBy('label');
    }

    public function backupTargets()
    {
        return $this->hasMany(BackupTarget::class)->orderBy('name');
    }

    public function deliveries()
    {
        return $this->hasMany(WebhookDelivery::class)->latest('id');
    }

    public static function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }

    public static function findByKey(?string $key): ?self
    {
        if (! $key) {
            return null;
        }

        return self::where('api_key_hash', self::hashKey($key))->where('status', 'active')->first();
    }

    // A new key replaces the old one at once. Only the hash is kept, so the key is shown once.
    public function issueApiKey(): string
    {
        $key = 'hub_' . Str::random(40);
        $this->forceFill(['api_key_hash' => self::hashKey($key), 'api_key_last4' => substr($key, -4)])->save();

        return $key;
    }

    public function issueWebhookSecret(): string
    {
        $secret = Str::random(48);
        $this->forceFill(['webhook_secret' => $secret])->save();

        return $secret;
    }

    public function sendsWebhooks(): bool
    {
        return $this->status === 'active' && $this->webhook_url && $this->webhook_secret;
    }
}
