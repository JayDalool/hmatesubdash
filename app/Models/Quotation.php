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
