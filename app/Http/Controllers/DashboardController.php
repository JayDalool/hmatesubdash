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

        $licenseCounts = \App\Support\Overview::countByStatus(ClientProductSubscription::query());
        $expiredLicenseCount = $licenseCounts['expired'] ?? 0;
        $expiringLicenseCount = $licenseCounts['expiring'] ?? 0;
        $totalLicenseCount = array_sum($licenseCounts);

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
