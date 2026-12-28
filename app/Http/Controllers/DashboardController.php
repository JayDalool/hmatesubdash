<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientProductSubscription;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('q');

        $query = Client::query();

        if ($search) {
            $query->where(function ($q) use ($search, $request) {
                $q->where('name', 'like', "%{$search}%");

                // Searching by host would reveal database details to users who cannot see them.
                if ($request->user()->can('credentials.view')) {
                    $q->orWhere('db_host', 'like', "%{$search}%");
                }
            });
        }

        $clients = $query->latest()->get();

        foreach ($clients as $client) {
            $now = Carbon::now();
            $end = $client->subscription_end_date
                ? Carbon::parse($client->subscription_end_date)
                : null;

            if (!$end || $now->gt($end)) {
                $client->status = 'Expired';
            } elseif ($now->diffInMonths($end) <= 3) {
                $client->status = 'Expiring Soon';
            } else {
                $client->status = 'Active';
            }
        }

        $licenseAlerts = ClientProductSubscription::with(['client', 'product'])->get();

        $expiredLicenseCount = $licenseAlerts
            ->filter(fn ($license) => $license->calculated_status === 'expired')
            ->count();

        $expiringLicenseCount = $licenseAlerts
            ->filter(fn ($license) => $license->calculated_status === 'expiring')
            ->count();

        $totalLicenseCount = $licenseAlerts->count();

        return view('dashboard', compact(
            'search',
            'clients',
            'expiredLicenseCount',
            'expiringLicenseCount',
            'totalLicenseCount'
        ));
    }
}
