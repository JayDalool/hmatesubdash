<?php

namespace App\Http\Controllers;

use App\Models\ClientProductSubscription;
use Illuminate\Http\Request;

class ExpiryAlertController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('q');
        $status = $request->input('status');

        $licenses = ClientProductSubscription::with(['client', 'product'])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('license_key', 'like', "%{$search}%")
                        ->orWhereHas('client', function ($clientQuery) use ($search) {
                            $clientQuery->where('name', 'like', "%{$search}%");
                        })
                        ->orWhereHas('product', function ($productQuery) use ($search) {
                            $productQuery->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->latest()
            ->get()
            ->filter(function ($license) use ($status) {
                $matchesBaseAlert = in_array($license->calculated_status, ['expiring', 'expired']);

                if (!$matchesBaseAlert) {
                    return false;
                }

                if (!$status) {
                    return true;
                }

                return $license->calculated_status === $status;
            })
            ->values();

        return view('expiry-alerts.index', compact('licenses', 'search', 'status'));
    }
}
