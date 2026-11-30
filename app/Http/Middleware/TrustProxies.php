<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * Everything in front of PHP is a proxy the operator put there — the
     * container's own nginx, a load balancer, Cloudflare. `*` is only safe
     * because the app is not reachable without one; an install exposed
     * directly must list its proxies in TRUSTED_PROXIES, or a caller decides
     * its own IP (and with it the login throttle key).
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    public function __construct()
    {
        $proxies = config('app.trusted_proxies');

        $this->proxies = filled($proxies)
            ? array_map('trim', explode(',', (string) $proxies))
            : '*';
    }

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;
}
