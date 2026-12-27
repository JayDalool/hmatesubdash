<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\ClientProductSubscription;

class Client extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'location',
        'db_host',
        'db_port',
        'db_name',
        'db_username',
        'db_password',
        'amount_paid',
        'status',
        'link',
    ];

    // The subscription columns still on this table (subscription_plan_id, dates, price_per_month,
    // discount_percent, term, is_suspended, suspended_features) are no longer read or written.
    // Subscriptions live in client_product_subscriptions; the columns go in a later migration.

    protected $casts = [
        'db_password' => 'encrypted',
        'amount_paid' => 'decimal:2',
    ];

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function notes()
    {
        return $this->hasMany(Note::class);
    }

    public function branches()
    {
        return $this->hasMany(Branch::class);
    }

    public function subscriptionHistories()
    {
        return $this->hasMany(SubscriptionHistory::class)
            ->orderByDesc('changed_at')
            ->orderByDesc('id');
    }


    // Every subscription of this client, its branches' included.
    public function productSubscriptions()
    {
        return $this->hasMany(ClientProductSubscription::class);
    }

    // Subscriptions that cover the whole client rather than one branch.
    public function clientSubscriptions()
    {
        return $this->hasMany(ClientProductSubscription::class)->whereNull('branch_id');
    }

    public function primarySubscription(): ?ClientProductSubscription
    {
        return ClientProductSubscription::primaryOf($this->clientSubscriptions);
    }

    public function subscriptionStatus(): string
    {
        return ClientProductSubscription::statusOf($this->primarySubscription());
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'client_product_subscriptions')
            ->withPivot(['license_key', 'start_date', 'end_date', 'status', 'price', 'notes'])
            ->withTimestamps();
    }
    public function quotations()
    {
        return $this->hasMany(Quotation::class)->latest('issue_date')->latest('id');
    }

    public function contracts()
    {
        return $this->hasMany(Contract::class)->latest('start_date')->latest('id');
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function installations()
    {
        return $this->hasMany(Installation::class)->orderBy('name');
    }

    public function vaultCredentials()
    {
        return $this->hasMany(VaultCredential::class)->orderBy('label');
    }

    public function backupTargets()
    {
        return $this->hasMany(BackupTarget::class)->orderBy('name');
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class)->latest('id');
    }

    public function reminderLogs()
    {
        return $this->hasMany(ReminderLog::class)->latest('sent_at');
    }

    public function productSubscriptionLogs()
    {
        return $this->hasMany(ClientProductSubscriptionLog::class)->latest();
    }
}
