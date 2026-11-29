<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application metrics (Prometheus text exposition)
    |--------------------------------------------------------------------------
    |
    | The /metrics endpoint is exposed for an internal scraper only (the edge
    | nginx denies it to the public). Counters and histograms are aggregated in
    | MySQL through promphp/prometheus_client_php so every PHP-FPM worker and
    | the queue container share the same numbers.
    |
    */

    'enabled' => env('METRICS_ENABLED', true),

    'namespace' => env('METRICS_NAMESPACE', 'shopnest'),

    // "pdo" (MySQL, shared between containers) or "memory" (tests only).
    'storage' => env('METRICS_STORAGE', 'pdo'),

    'table_prefix' => env('METRICS_TABLE_PREFIX', 'prometheus_'),

    'histogram_buckets' => [0.05, 0.1, 0.25, 0.5, 1.0, 2.0, 5.0, 10.0],

    // Paths that are never counted: health checks and the scrape itself would
    // otherwise dominate the request counters.
    'ignored_paths' => [
        'health',
        'api/health',
        'metrics',
        'up',
    ],

];
