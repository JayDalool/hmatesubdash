<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    // The methods every payment form offers (value => label).
    public const METHODS = [
        'bank transfer' => 'Bank transfer',
        'cash' => 'Cash',
        'cheque' => 'Cheque',
        'card' => 'Card',
        'online' => 'Online',
        'other' => 'Other',
    ];

    protected $fillable = [
        'amount',
        'currency',
        'paid_at',
        'method',
        'client_id',
        'branch_id',
        'client_product_subscription_id',
        'contract_id',
        'reference',
        'invoice_reference',
    ];

    protected $casts = [
        'paid_at' => 'date',
        'amount' => 'decimal:2',
    ];


    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    // Invoice scans. HUB records invoice numbers; it does not issue invoices.
    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function subscription()
    {
        return $this->belongsTo(ClientProductSubscription::class, 'client_product_subscription_id');
    }

}
