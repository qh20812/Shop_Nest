<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /metrics is for an internal scraper only.
 *
 * The edge nginx already answers 403 for that path, but defence in depth: a
 * request that travelled through the public proxy carries X-Forwarded-For, and
 * one coming from a public address is rejected as well.
 */
class RejectExternalMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->headers->has('X-Forwarded-For') || ! $this->isInternalAddress($request->ip())) {
            abort(403, 'Metrics are not exposed publicly.');
        }

        return $next($request);
    }

    private function isInternalAddress(?string $ip): bool
    {
        if ($ip === null) {
            return false;
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }
}
