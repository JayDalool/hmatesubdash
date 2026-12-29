<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccessRequest extends Model
{
    public const STATUSES = [
        'pending' => 'Waiting for approval',
        'approved' => 'Approved',
        'active' => 'In session',
        'closed' => 'Closed',
        'rejected' => 'Rejected',
        'revoked' => 'Revoked',
        'expired' => 'Expired',
        'cancelled' => 'Cancelled',
    ];

    public const BADGES = [
        'pending' => 'bg-amber-100 text-amber-800',
        'approved' => 'bg-sky-100 text-sky-700',
        'active' => 'bg-emerald-100 text-emerald-700',
        'closed' => 'bg-slate-200 text-slate-700',
        'rejected' => 'bg-rose-100 text-rose-700',
        'revoked' => 'bg-rose-100 text-rose-700',
        'expired' => 'bg-slate-200 text-slate-700',
        'cancelled' => 'bg-slate-100 text-slate-500',
    ];

    public const OUTCOMES = ['resolved' => 'Resolved', 'partly_resolved' => 'Partly resolved', 'not_resolved' => 'Not resolved', 'no_action' => 'No action taken'];

    // Access is granted (or in use) only in these states, and only until expires_at.
    public const LIVE = ['approved', 'active'];

    // A session that ended without the technician closing it; its work summary is written afterwards.
    public const ENDED_UNCLOSED = ['revoked', 'expired'];

    protected $fillable = ['client_id', 'branch_id', 'installation_id', 'ticket_id', 'environment', 'reason', 'scope', 'requested_minutes', 'technician_user_id'];

    // Integer casts so `===` against a user id holds whatever the driver or the form returned.
    protected $casts = [
        'requested_by_user_id' => 'integer',
        'technician_user_id' => 'integer',
        'approver_user_id' => 'integer',
        'ended_by_user_id' => 'integer',
        'decided_at' => 'datetime',
        'expires_at' => 'datetime',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public static function nextNumber(): string
    {
        return DocumentNumber::next(self::class, 'A');
    }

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

    public function ticket()
    {
        return $this->belongsTo(Ticket::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'technician_user_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }

    public function endedBy()
    {
        return $this->belongsTo(User::class, 'ended_by_user_id');
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE, true) && $this->expires_at?->isFuture();
    }

    // Work summary still owed: the session started and was revoked or expired before one was written.
    // A session in progress owes nothing yet: it is closed with its summary.
    public function needsSummary(): bool
    {
        return $this->started_at !== null && $this->work_performed === null && in_array($this->status, self::ENDED_UNCLOSED, true);
    }

    public function durationMinutes(): ?int
    {
        return $this->started_at && $this->ended_at ? (int) $this->started_at->diffInMinutes($this->ended_at) : null;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function statusBadge(): string
    {
        return self::BADGES[$this->status] ?? 'bg-slate-100 text-slate-700';
    }
}
