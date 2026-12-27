<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function store(Request $request, Client $client)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0',
            'paid_at' => 'required|date',
            'method' => 'nullable|string|max:255',
            'branch_id' => [
                'nullable',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('client_id', $client->id)),
            ],
        ]);

        $client->payments()->create([
            'amount' => $data['amount'],
            'paid_at' => $data['paid_at'],
            'method' => $data['method'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
        ]);

        return isset($data['branch_id'])
            ? redirect()->route('branches.show', [$client, $data['branch_id']])->with('success', 'Branch payment recorded.')
            : redirect()->route('clients.show', $client)->with('success', 'Client payment recorded.');
    }

    public function update(Request $request, Payment $payment)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0',
            'paid_at' => 'required|date',
            'method' => 'nullable|string|max:255',
        ]);

        $payment->update($request->only(['amount', 'paid_at', 'method']));
        return back()->with('success', 'Payment updated.');
    }

    public function destroy(Payment $payment)
    {
        $payment->delete();
        return back()->with('success', 'Payment deleted.');
    }
}
