<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Http\Request;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('q');

        $query = Client::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('db_host', 'like', "%{$search}%");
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

        return view('dashboard', compact('search', 'clients'));
    }
}
