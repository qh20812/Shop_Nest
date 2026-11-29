<?php

namespace App\Http\Middleware;

use App\Services\MetricsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Records one counter increment and one histogram observation per handled
 * request. Static assets never reach PHP, so this is effectively "application
 * requests per second" and "application latency".
 */
class RecordHttpMetrics
{
    public function __construct(private MetricsService $metrics) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        $response = $next($request);

        if (in_array($request->path(), (array) config('metrics.ignored_paths', []), true)) {
            return $response;
        }

        try {
            $this->metrics->recordRequest(
                $request->method(),
                $this->routeLabel($request),
                $response->getStatusCode(),
                microtime(true) - $startedAt,
            );
        } catch (Throwable $e) {
            // Metrics are observability only; never let them fail a request.
            report($e);
        }

        return $response;
    }

    private function routeLabel(Request $request): string
    {
        $route = $request->route();

        if ($route === null) {
            return 'not_found';
        }

        // Route names are stable; URIs keep the parameter placeholders
        // ("products/{product}") so label cardinality stays bounded.
        return (string) ($route->getName() ?? $route->uri());
    }
}
