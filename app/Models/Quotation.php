<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quotation extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'rejected' => 'Rejected'];

    protected $fillable = ['client_id', 'status', 'issue_date', 'valid_until', 'currency', 'tax_percent', 'notes'];

    protected $casts = [
        'issue_date' => 'date',
        'valid_until' => 'date',
        'tax_percent' => 'decimal:2',
        'decided_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function items()
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function contract()
    {
        return $this->hasOne(Contract::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function subtotal(): float
    {
        return round($this->items->sum(fn (QuotationItem $item) => $item->total()), 2);
    }

    public function tax(): float
    {
        return round($this->subtotal() * (float) $this->tax_percent / 100, 2);
    }

    public function total(): float
    {
        return round($this->subtotal() + $this->tax(), 2);
    }

    // Accepting writes the total to the contract value and its first instalment, decimal(12,2).
    public const MAX_TOTAL = 9999999999.99;

    /**
     * What accepting would write that its column cannot hold, as messages by field:
     * items.{i}.unit_price for a line's subscription (checked only when subscriptions are made
     * from the lines), total for the contract.
     */
    public function overLimits(bool $withSubscriptions = true): array
    {
        $errors = [];
        if ($withSubscriptions) {
            foreach ($this->items as $i => $item) {
                if (max($item->listPrice(), $item->pricePerTerm()) > QuotationItem::MAX_PRICE_PER_TERM) {
                    $errors["items.{$i}.unit_price"] = 'Line ' . ($i + 1) . ': price per term × quantity comes to more than '
                        . number_format(QuotationItem::MAX_PRICE_PER_TERM, 2) . ', the most a subscription can be priced at.';
                }
            }
        }
        if ($this->total() > self::MAX_TOTAL) {
            $errors['total'] = 'The total comes to more than ' . number_format(self::MAX_TOTAL, 2) . ', the most a contract can be worth.';
        }

        return $errors;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'sent'], true);
    }

    // An undecided quotation past its valid-until date can no longer be accepted.
    public function isExpired(): bool
    {
        return $this->isEditable() && $this->valid_until && $this->valid_until->lt(today());
    }

    public function statusLabel(): string
    {
        return $this->isExpired() ? 'Expired' : (self::STATUSES[$this->status] ?? ucfirst($this->status));
    }

    public static function nextNumber(): string
    {
        return DocumentNumber::next(self::class, 'Q');
    }
}
