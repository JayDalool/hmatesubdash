<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\PaymentInstalment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// The agreed payment schedule of a contract. Payments are not tied to one instalment; they
// fill the schedule oldest first (Contract::schedule()), so editing it never orphans a payment.
class PaymentInstalmentController extends Controller
{
    public function store(Request $request, Contract $contract)
    {
        $contract->instalments()->create($this->validated($request));
        $this->log($contract, 'Instalment added');

        return $this->back($contract, 'Instalment added.');
    }

    public function update(Request $request, PaymentInstalment $instalment)
    {
        $instalment->update($this->validated($request));
        $this->log($instalment->contract, 'Instalment changed');

        return $this->back($instalment->contract, 'Instalment updated.');
    }

    public function destroy(PaymentInstalment $instalment)
    {
        $contract = $instalment->contract;
        $instalment->delete();
        $this->log($contract, 'Instalment removed');

        return $this->back($contract, 'Instalment removed.');
    }

    // Replace the schedule with equal instalments; the last one absorbs the rounding.
    public function split(Request $request, Contract $contract)
    {
        $data = $request->validate([
            'count' => 'required|integer|min:1|max:120',
            'first_due_date' => 'required|date',
            'every' => 'required|in:1,3,6,12',
        ]);

        // In whole cents: float division can leave the last instalment a cent off.
        $totalCents = (int) round((float) $contract->value * 100);
        $count = (int) $data['count'];
        $eachCents = intdiv($totalCents, $count);
        $first = Carbon::parse($data['first_due_date']);

        DB::transaction(function () use ($contract, $count, $eachCents, $totalCents, $first, $data) {
            $contract->instalments()->delete();
            for ($i = 0; $i < $count; $i++) {
                $contract->instalments()->create([
                    'due_date' => $first->copy()->addMonthsNoOverflow($i * (int) $data['every']),
                    'amount' => ($i === $count - 1 ? $totalCents - $eachCents * ($count - 1) : $eachCents) / 100,
                    'description' => 'Instalment ' . ($i + 1) . " of {$count}",
                ]);
            }
        });

        $this->log($contract, "Schedule split into {$count} instalments");

        return $this->back($contract, "Schedule replaced with {$count} instalment" . ($count === 1 ? '' : 's') . '.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'due_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01|max:9999999999.99', // decimal(12,2)
            'description' => 'nullable|string|max:255',
            'invoice_reference' => 'nullable|string|max:100',
        ]);
    }

    private function back(Contract $contract, string $message)
    {
        return redirect()->route('contracts.show', $contract)->with('success', $message);
    }

    private function log(Contract $contract, string $message): void
    {
        activity('commercial')
            ->causedBy(auth()->user())
            ->performedOn($contract)
            ->withProperties(['number' => $contract->number, 'scheduled_total' => $contract->fresh()->scheduledTotal()])
            ->log($message);
    }
}
