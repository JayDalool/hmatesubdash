<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentInstalment extends Model
{
    protected $fillable = ['due_date', 'amount', 'description', 'invoice_reference'];

    protected $casts = [
        'due_date' => 'date',
        'amount' => 'decimal:2',
    ];

    // Filled in by Contract::schedule(): how much of this instalment the payments cover.
    public float $paid = 0;

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function outstanding(): float
    {
        return round(max(0, (float) $this->amount - $this->paid), 2);
    }

    public function status(): string
    {
        if ($this->outstanding() <= 0) {
            return 'paid';
        }
        if ($this->due_date->lt(today())) {
            return 'overdue';
        }

        return $this->paid > 0 ? 'partial' : 'due';
    }
}
