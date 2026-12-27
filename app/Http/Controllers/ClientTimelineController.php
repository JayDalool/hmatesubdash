<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Support\ClientTimeline;
use Illuminate\Http\Request;

class ClientTimelineController extends Controller
{
    public function __invoke(Request $request, Client $client)
    {
        $type = array_key_exists($request->query('type'), ClientTimeline::LABELS) ? $request->query('type') : null;

        return view('clients.timeline', [
            'client' => $client,
            'type' => $type,
            'events' => ClientTimeline::for($client, $request->user(), $type),
        ]);
    }
}
