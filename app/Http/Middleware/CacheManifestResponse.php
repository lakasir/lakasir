<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The PWA manifest is generated per request but never changes between
 * deploys, so it should not be re-fetched on every page load. Without this it
 * answers with `no-cache, private`, which also keeps Cloudflare from caching
 * it at all. Only the manifest path is touched: every other response keeps
 * whatever cache headers it set.
 */
class CacheManifestResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->is('manifest.json')) {
            $response->headers->set('Cache-Control', 'public, max-age=86400');
        }

        return $response;
    }
}
