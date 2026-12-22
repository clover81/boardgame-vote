<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class PrivateDiscovery
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->canEditSharedCatalog() === true, 403);

        Inertia::encryptHistory();
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
