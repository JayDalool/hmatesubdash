<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'client_id',
        'name',
        'location',
        'db_host',
        'db_name',
        'db_port',
        'db_username',
        'db_password',
        'link',
    ];

    // The subscription columns still on this table are no longer read or written; branch
    // subscriptions live in client_product_subscriptions with this branch's id.

    protected $casts = [
        'db_password' => 'encrypted',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function subscriptions()
    {
        return $this->hasMany(ClientProductSubscription::class);
    }

    public function primarySubscription(): ?ClientProductSubscription
    {
        return ClientProductSubscription::primaryOf($this->subscriptions);
    }

    public function subscriptionStatus(): string
    {
        return ClientProductSubscription::statusOf($this->primarySubscription());
    }

    public function notes()
    {
        return $this->hasMany(Note::class);
    }

    public function subscriptionHistories()
    {
        return $this->hasMany(SubscriptionHistory::class)
            ->orderByDesc('changed_at')
            ->orderByDesc('id');
    }
}
