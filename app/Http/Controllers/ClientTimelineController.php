<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Support\ClientTimeline;
use Illuminate\Http\Request;

class ClientTimelineController extends Controller
{
    public function __invoke(Request $request, Client $client)
    {
        $types = ClientTimeline::types($request->user());
        // ?type[]= arrives as an array; anything but a known type shows every visible type.
        $requested = $request->query('type');
        $type = is_string($requested) && array_key_exists($requested, $types) ? $requested : null;

        return view('clients.timeline', [
            'client' => $client,
            'types' => $types,
            'type' => $type,
            'events' => ClientTimeline::for($client, $request->user(), $type),
        ]);
    }
}
