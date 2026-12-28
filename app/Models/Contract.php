<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Contract extends Model
{
    public const STATUSES = [
        'draft' => 'Draft',
        'active' => 'Active',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'terminated' => 'Terminated',
    ];

    public const STATUS_BADGES = [
        'draft' => 'bg-slate-100 text-slate-700',
        'active' => 'bg-emerald-100 text-emerald-700',
        'completed' => 'bg-indigo-100 text-indigo-700',
        'cancelled' => 'bg-rose-100 text-rose-700',
        'terminated' => 'bg-rose-100 text-rose-700',
    ];

    protected $fillable = [
        'client_id', 'quotation_id', 'status', 'issue_date', 'start_date', 'end_date',
        'value', 'currency', 'terms', 'notes', 'status_reason',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'start_date' => 'date',
        'end_date' => 'date',
        'value' => 'decimal:2',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    public function instalments()
    {
        return $this->hasMany(PaymentInstalment::class)->orderBy('due_date')->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at')->orderBy('id');
    }

    public function subscriptions()
    {
        return $this->hasMany(ClientProductSubscription::class);
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public static function nextNumber(): string
    {
        return DocumentNumber::next(self::class, 'C');
    }

    /**
     * The instalments with what the payments cover of each, oldest due first. Payments are
     * taken in date order and fill instalments in due-date order, so a partial payment leaves
     * the rest of that instalment outstanding and an overpayment rolls into the next one.
     */
    public function schedule(): Collection
    {
        $available = (float) $this->payments->sum('amount');

        return $this->instalments->each(function (PaymentInstalment $instalment) use (&$available) {
            $instalment->paid = round(min((float) $instalment->amount, max(0, $available)), 2);
            $available -= $instalment->paid;
        });
    }

    public function paidTotal(): float
    {
        return round((float) $this->payments->sum('amount'), 2);
    }

    public function scheduledTotal(): float
    {
        return round((float) $this->instalments->sum('amount'), 2);
    }

    // What the client still owes on the contract's value.
    public function balance(): float
    {
        return round((float) $this->value - $this->paidTotal(), 2);
    }

    public function overdueAmount(): float
    {
        return round($this->schedule()->filter(fn ($i) => $i->status() === 'overdue')->sum(fn ($i) => $i->outstanding()), 2);
    }

    public function nextDue(): ?PaymentInstalment
    {
        return $this->schedule()->first(fn ($i) => $i->outstanding() > 0);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['draft', 'active'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function statusBadge(): string
    {
        return self::STATUS_BADGES[$this->status] ?? 'bg-slate-100 text-slate-700';
    }
}
