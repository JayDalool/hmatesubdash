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

        $clients = $query->with('clientSubscriptions')->latest()->get();

        $licenseAlerts = ClientProductSubscription::with(['client', 'product'])->get();

        $expiredLicenseCount = $licenseAlerts
            ->filter(fn ($license) => $license->calculated_status === 'expired')
            ->count();

        $expiringLicenseCount = $licenseAlerts
            ->filter(fn ($license) => $license->calculated_status === 'expiring')
            ->count();

        $totalLicenseCount = $licenseAlerts->count();

        $overview = \App\Support\Overview::for($request->user(), $request->integer('product_id') ?: null);

        return view('dashboard', compact(
            'overview',
            'search',
            'clients',
            'expiredLicenseCount',
            'expiringLicenseCount',
            'totalLicenseCount'
        ));
    }
}
