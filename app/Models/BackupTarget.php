<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class BackupTarget extends Model
{
    public const HEALTH_LABELS = [
        'ok' => 'OK',
        'failed' => 'Failed',
        'outdated' => 'Out of date',
        'not_configured' => 'Not configured',
        'unknown' => 'No result yet',
    ];

    public const HEALTH_BADGES = [
        'ok' => 'bg-emerald-100 text-emerald-700',
        'failed' => 'bg-rose-100 text-rose-700',
        'outdated' => 'bg-amber-100 text-amber-800',
        'not_configured' => 'bg-slate-200 text-slate-700',
        'unknown' => 'bg-slate-100 text-slate-600',
    ];

    protected $fillable = [
        'client_id', 'branch_id', 'installation_id', 'name', 'type', 'schedule', 'expected_every_hours',
        'location', 'capacity_gb', 'configuration', 'notes',
    ];

    protected $casts = [
        'last_success_at' => 'datetime',
        'last_checked_at' => 'datetime',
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

    public function checks()
    {
        return $this->hasMany(BackupCheck::class)->latest('checked_at')->latest('id');
    }

    public function followups()
    {
        return $this->hasMany(BackupFollowup::class)->orderByRaw('resolved_at is not null')->orderBy('due_date');
    }

    public function openFollowups()
    {
        return $this->hasMany(BackupFollowup::class)->whereNull('resolved_at');
    }

    /**
     * What staff need to know at a glance. Failed and not configured come from the last result;
     * otherwise a backup whose last success is older than its expected interval (plus grace) is
     * out of date, whatever the last status said.
     */
    public function health(): string
    {
        if ($this->status === 'not_configured') {
            return 'not_configured';
        }
        if ($this->status === 'failed') {
            return 'failed';
        }
        if (! $this->last_success_at) {
            return 'unknown';
        }

        $deadline = $this->last_success_at->copy()->addHours($this->expected_every_hours + config('backups.grace_hours'));

        return now()->gt($deadline) ? 'outdated' : 'ok';
    }

    public function atRisk(): bool
    {
        return $this->health() !== 'ok';
    }

    public function healthLabel(): string
    {
        return self::HEALTH_LABELS[$this->health()];
    }

    public function healthBadge(): string
    {
        return self::HEALTH_BADGES[$this->health()];
    }

    // Records a result and keeps it in the history.
    public function record(string $status, ?\DateTimeInterface $lastSuccessAt, ?string $note, string $source, ?User $user): BackupCheck
    {
        // Eloquent stores a date's wall-clock time as if it were in the app timezone, so a time
        // reported with another offset (e.g. +14:00) would be stored hours off. Convert it first.
        $lastSuccess = $lastSuccessAt
            ? Carbon::instance($lastSuccessAt)->setTimezone(config('app.timezone'))
            : ($status === 'successful' ? now() : null);

        $this->status = $status;
        $this->last_checked_at = now();
        if ($lastSuccess && (! $this->last_success_at || $this->last_success_at->lt($lastSuccess))) {
            $this->last_success_at = $lastSuccess;
        }
        $this->save();

        return $this->checks()->create([
            'status' => $status,
            'checked_at' => now(),
            'last_success_at' => $lastSuccess,
            'source' => $source,
            'user_id' => $user?->id,
            'note' => $note,
        ]);
    }
}
