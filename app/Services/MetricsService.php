<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Prometheus\CollectorRegistry;
use Prometheus\RenderTextFormat;
use Prometheus\Storage\Adapter;
use Prometheus\Storage\InMemory;
use Prometheus\Storage\PDO as PdoStorage;
use Throwable;

/**
 * Thin wrapper around promphp/prometheus_client_php.
 *
 * Metrics must never break a request, so every write is defensive: a broken
 * metrics table or a saturated database logs nothing more than a debug line.
 */
class MetricsService
{
    // Aggregated per PHP-FPM worker and per queue container through the PDO
    // adapter, so every request path reports into the same registry.

    private ?CollectorRegistry $registry = null;

    public function enabled(): bool
    {
        return (bool) config('metrics.enabled', true);
    }

    public function registry(): CollectorRegistry
    {
        return $this->registry ??= new CollectorRegistry($this->storage());
    }

    public function storage(): Adapter
    {
        if (config('metrics.storage') === 'memory') {
            return new InMemory;
        }

        return new PdoStorage(
            DB::connection()->getPdo(),
            (string) config('metrics.table_prefix', 'prometheus_')
        );
    }

    public function recordRequest(string $method, string $route, int $status, float $seconds): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $registry = $this->registry();
            $namespace = (string) config('metrics.namespace', 'shopnest');

            $registry
                ->getOrRegisterCounter(
                    $namespace,
                    'http_requests_total',
                    'Total number of HTTP requests handled by the application.',
                    ['method', 'route', 'status']
                )
                ->inc([$method, $route, (string) $status]);

            $registry
                ->getOrRegisterHistogram(
                    $namespace,
                    'http_request_duration_seconds',
                    'HTTP request duration in seconds.',
                    ['method', 'route'],
                    (array) config('metrics.histogram_buckets', [])
                )
                ->observe($seconds, [$method, $route]);

            $registry
                ->getOrRegisterGauge(
                    $namespace,
                    'app_up',
                    '1 when the application can render metrics.',
                    []
                )
                ->set(1);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function render(): string
    {
        $renderer = new RenderTextFormat;

        return $renderer->render($this->registry()->getMetricFamilySamples());
    }
}
