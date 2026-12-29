<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contract;
use App\Models\Payment;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function store(Request $request, Client $client)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:99999999.99', // decimal(10,2)
            'paid_at' => 'required|date',
            'method' => 'nullable|string|max:255',
            'reference' => 'nullable|string|max:100',
            'invoice_reference' => 'nullable|string|max:100',
            'contract_id' => [
                'nullable', 'integer',
                Rule::exists('contracts', 'id')->where(fn ($query) => $query->where('client_id', $client->id)),
            ],
            'branch_id' => [
                'nullable', 'integer',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('client_id', $client->id)),
            ],
            'invoice_scan' => 'nullable|file|max:' . config('commercial.attachment_max_kb') . '|mimes:pdf,jpg,jpeg,png',
        ]);

        $payment = $client->payments()->create([
            'amount' => $data['amount'],
            // Kept with the payment, so a later change of the Settings currency does not relabel it.
            'currency' => isset($data['contract_id']) ? Contract::whereKey($data['contract_id'])->value('currency') : Settings::currency(),
            'paid_at' => $data['paid_at'],
            'method' => $data['method'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
            'client_product_subscription_id' => $this->onlySubscriptionId($client, $data['branch_id'] ?? null),
            'contract_id' => $data['contract_id'] ?? null,
            'reference' => $data['reference'] ?? null,
            'invoice_reference' => $data['invoice_reference'] ?? null,
        ]);

        if ($scan = $request->file('invoice_scan')) {
            $payment->attachments()->create([
                'original_name' => mb_substr($scan->getClientOriginalName(), 0, 255),
                'path' => $scan->store("attachments/payments/{$payment->id}", config('commercial.attachments_disk')),
                'mime_type' => $scan->getMimeType(),
                'size' => $scan->getSize(),
                'uploaded_by_user_id' => $request->user()->id,
            ]);
        }

        if (! empty($data['contract_id'])) {
            return redirect()->route('contracts.show', $data['contract_id'])->with('success', 'Payment recorded against the contract.');
        }

        return isset($data['branch_id'])
            ? redirect()->route('branches.show', [$client, $data['branch_id'], 'tab' => 'payments'])->with('success', 'Branch payment recorded.')
            : redirect()->route('clients.show', $client)->with('success', 'Client payment recorded.');
    }

    public function update(Request $request, Payment $payment)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.01|max:99999999.99', // decimal(10,2)
            'paid_at' => 'required|date',
            'method' => 'nullable|string|max:255',
            'reference' => 'nullable|string|max:100',
            'invoice_reference' => 'nullable|string|max:100',
            'contract_id' => [
                'nullable', 'integer',
                Rule::exists('contracts', 'id')->where(fn ($query) => $query->where('client_id', $payment->client_id)),
            ],
        ]);

        $contract = $request->has('contract_id') ? ['contract_id' => $request->input('contract_id') ?: null] : [];
        if ($contract['contract_id'] ?? null) {
            // Moved onto a contract: it is in that contract's currency.
            $contract['currency'] = Contract::whereKey($contract['contract_id'])->value('currency');
        }
        $payment->update($request->only(['amount', 'paid_at', 'method', 'reference', 'invoice_reference']) + $contract);
        return back()->with('success', 'Payment updated.');
    }

    public function destroy(Payment $payment)
    {
        // The scan belongs to the payment; left behind it would be an invoice nobody can reach
        // from the UI. Files go only after the rows are gone, so a failed delete keeps both.
        $paths = $payment->attachments()->pluck('path');

        DB::transaction(function () use ($payment) {
            $payment->attachments()->delete();
            $payment->delete();
        });

        Storage::disk(config('commercial.attachments_disk'))->delete($paths->all());

        return back()->with('success', 'Payment deleted.');
    }

    // Link the payment to a subscription only when there is no doubt which one it pays for.
    // With several, it stays unlinked until payments are matched to contract instalments.
    private function onlySubscriptionId(Client $client, ?int $branchId): ?int
    {
        $ids = $client->productSubscriptions()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))
            ->pluck('id');

        return $ids->count() === 1 ? $ids->first() : null;
    }
}
