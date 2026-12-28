<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    public const OPEN_STATUSES = ['new', 'open', 'in_progress', 'pending_customer'];

    public const STATUS_BADGES = [
        'new' => 'bg-indigo-100 text-indigo-700',
        'open' => 'bg-blue-100 text-blue-700',
        'in_progress' => 'bg-amber-100 text-amber-700',
        'pending_customer' => 'bg-slate-100 text-slate-700',
        'resolved' => 'bg-emerald-100 text-emerald-700',
        'closed' => 'bg-slate-200 text-slate-600',
    ];

    public const PRIORITY_BADGES = [
        'low' => 'bg-slate-100 text-slate-600',
        'medium' => 'bg-blue-100 text-blue-700',
        'high' => 'bg-amber-100 text-amber-800',
        'critical' => 'bg-rose-100 text-rose-700',
    ];

    protected $fillable = [
        'client_id', 'branch_id', 'installation_id', 'client_product_subscription_id', 'external_id', 'source',
        'subject', 'category', 'priority', 'status', 'department', 'assigned_user_id',
        'reporter_name', 'reporter_email',
    ];

    protected $casts = [
        'escalated_at' => 'datetime',
        'first_response_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
        'last_activity_at' => 'datetime',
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

    public function subscription()
    {
        return $this->belongsTo(ClientProductSubscription::class, 'client_product_subscription_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function messages()
    {
        return $this->hasMany(TicketMessage::class)->orderBy('created_at')->orderBy('id');
    }

    public function deliveries()
    {
        return $this->hasMany(WebhookDelivery::class)->latest('id');
    }

    public static function nextNumber(): string
    {
        return DocumentNumber::next(self::class, 'T');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    // Replies go back to H-Mate only for tickets that came from it.
    public function syncsToHmate(): bool
    {
        return $this->source === 'hmate' && $this->external_id && $this->installation?->sendsWebhooks();
    }

    public function statusLabel(): string
    {
        return config("tickets.statuses.{$this->status}", ucfirst($this->status));
    }

    public function priorityLabel(): string
    {
        return config("tickets.priorities.{$this->priority}.label", ucfirst($this->priority));
    }

    public function firstResponseDue(): ?Carbon
    {
        $hours = config("tickets.priorities.{$this->priority}.first_response_hours");

        return $hours ? $this->created_at?->copy()->addHours($hours) : null;
    }

    public function resolutionDue(): ?Carbon
    {
        $hours = config("tickets.priorities.{$this->priority}.resolution_hours");

        return $hours ? $this->created_at?->copy()->addHours($hours) : null;
    }

    // Still waiting for a first staff reply after the target.
    public function isResponseOverdue(): bool
    {
        $due = $this->firstResponseDue();

        return $due && ! $this->first_response_at && $this->isOpen() && now()->gt($due);
    }

    // Answered, but after the target (for reports).
    public function respondedLate(): bool
    {
        $due = $this->firstResponseDue();

        return $due && $this->first_response_at && $this->first_response_at->gt($due);
    }

    public function isResolutionOverdue(): bool
    {
        $due = $this->resolutionDue();

        return $due && $this->isOpen() && now()->gt($due);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && ($this->isResponseOverdue() || $this->isResolutionOverdue());
    }
}
