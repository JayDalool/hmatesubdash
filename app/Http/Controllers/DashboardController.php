<?php

namespace App\Http\Controllers;

use App\Support\Overview;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    // Figures only; finding a client is the global search's job (route 'search').
    public function index(Request $request)
    {
        return view('dashboard', [
            'overview' => Overview::for($request->user(), $request->integer('product_id') ?: null),
        ]);
    }
}
