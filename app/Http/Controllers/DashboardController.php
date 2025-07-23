<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');

        $query = Client::query();

        if ($search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%");
        }

        $clients = $query->get();

        // Add status to each client
        foreach ($clients as $client) {
            $now = Carbon::now();
            $end = $client->subscription_end_date ? Carbon::parse($client->subscription_end_date) : null;

            if (!$end || $now->gt($end)) {
                $client->status = 'Expired';
            } elseif ($now->diffInMonths($end) <= 3) {
                $client->status = 'Expiring Soon';
            } else {
                $client->status = 'Active';
            }
        }

        // Stats
        $totalClients   = $clients->count();
        $activeClients  = $clients->where('status', 'Active')->count();
        $expiringSoon   = $clients->where('status', 'Expiring Soon')->count();
        $expiredClients = $clients->where('status', 'Expired')->count();

        return view('dashboard', compact(
            'search',
            'clients',
            'totalClients',
            'activeClients',
            'expiringSoon',
            'expiredClients'
        ));
    }
}
