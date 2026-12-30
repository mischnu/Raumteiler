<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vorgeschalteter Proxy (TRUSTED_PROXIES in der .env):
 * Die App sieht dann die echte IP der Besucher (Rate-Limits, Protokoll)
 * und erkennt HTTPS über X-Forwarded-Proto.
 */
class TrustConfiguredProxies
{
    public function handle(Request $request, Closure $next): Response
    {
        $proxies = config('app.trusted_proxies');

        if (filled($proxies)) {
            $ips = $proxies === '*'
                ? [$request->server('REMOTE_ADDR')]
                : array_map('trim', explode(',', (string) $proxies));

            Request::setTrustedProxies(
                array_values(array_filter($ips)),
                Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
            );
        }

        return $next($request);
    }
}
