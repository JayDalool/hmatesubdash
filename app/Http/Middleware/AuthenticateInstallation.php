<?php

namespace App\Http\Middleware;

use App\Models\Installation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// API calls from H-Mate installations: "Authorization: Bearer <installation API key>".
class AuthenticateInstallation
{
    public function handle(Request $request, Closure $next): Response
    {
        // Always answer in JSON, including validation errors.
        $request->headers->set('Accept', 'application/json');

        $installation = Installation::findByKey($request->bearerToken());
        if (! $installation) {
            return response()->json(['message' => 'Invalid or missing API key.'], 401);
        }

        if (! $installation->last_seen_at || $installation->last_seen_at->lt(now()->subMinute())) {
            $installation->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        $request->attributes->set('installation', $installation);

        return $next($request);
    }
}
