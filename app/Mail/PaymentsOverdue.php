<?php

namespace App\Mail;

use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

// Sent straight away, not queued: each instalment's paid share is worked out by
// Contract::schedule() and is not a stored column, so it would not survive serialising.
class PaymentsOverdue extends Mailable
{
    use Queueable, SerializesModels;

    // Outstanding amounts per currency, e.g. ['JOD' => 300.0, 'USD' => 1200.0].
    public array $totals;

    // $instalments: overdue instalments, each with its contract (and client) set.
    public function __construct(public Collection $instalments)
    {
        $this->totals = Money::byCurrency($instalments, fn ($i) => $i->outstanding(), fn ($i) => $i->contract->currency);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Overdue payments: {$this->instalments->count()} (" . Money::formatTotals($this->totals) . ')');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.payments.overdue');
    }
}
