<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Throwable;

/**
 * Liveness/readiness probe used by the deploy pipeline (and by uptime checks).
 *
 * GET /health      – public, cheapest meaningful check
 * GET /api/health  – same payload under the /api prefix (proxied by nginx)
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'cache' => $this->checkCache(),
            'queue' => $this->checkQueue(),
            'storage' => $this->checkStorage(),
        ];

        $healthy = true;

        foreach ($checks as $check) {
            if (! $check['ok']) {
                $healthy = false;
                break;
            }
        }

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'environment' => app()->environment(),
            'checks' => $checks,
            'timestamp' => now()->toIso8601String(),
        ], $healthy ? 200 : 503, [], JSON_PRETTY_PRINT);
    }

    /**
     * @return array{ok: bool, latency_ms?: float, driver?: string, error?: string}
     */
    private function checkDatabase(): array
    {
        $startedAt = microtime(true);

        try {
            DB::connection()->select('select 1');

            return [
                'ok' => true,
                'driver' => DB::connection()->getDriverName(),
                'latency_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => Str::limit($e->getMessage(), 200)];
        }
    }

    /**
     * @return array{ok: bool, driver?: string, error?: string}
     */
    private function checkCache(): array
    {
        try {
            $key = 'health:probe:'.Str::random(8);
            Cache::put($key, 'ok', 5);
            $value = Cache::pull($key);

            return [
                'ok' => $value === 'ok',
                'driver' => (string) config('cache.default'),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => Str::limit($e->getMessage(), 200)];
        }
    }

    /**
     * @return array{ok: bool, driver?: string, pending?: int, error?: string}
     */
    private function checkQueue(): array
    {
        try {
            return [
                'ok' => true,
                'driver' => (string) config('queue.default'),
                'pending' => Queue::size(),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => Str::limit($e->getMessage(), 200)];
        }
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    private function checkStorage(): array
    {
        $paths = [storage_path(), base_path('bootstrap/cache')];

        foreach ($paths as $path) {
            if (! is_dir($path) || ! is_writable($path)) {
                return ['ok' => false, 'error' => "not writable: {$path}"];
            }
        }

        // The log file itself must be writable by the PHP-FPM user. When an
        // `artisan` command run as root leaves laravel.log owned by root, every
        // request that reports an error ends in a 500 instead of a log line.
        $logDir = storage_path('logs');
        $logFile = $logDir.'/laravel.log';

        if (is_dir($logDir)) {
            if (is_file($logFile) && ! is_writable($logFile)) {
                return ['ok' => false, 'error' => "log file not writable: {$logFile}"];
            }

            if (! is_file($logFile) && ! is_writable($logDir)) {
                return ['ok' => false, 'error' => "log directory not writable: {$logDir}"];
            }

            try {
                $probe = $logDir.'/.health-probe-'.getmypid();
                $written = @file_put_contents($probe, 'ok');

                if ($written === false) {
                    return ['ok' => false, 'error' => "cannot create files in {$logDir}"];
                }

                @unlink($probe);
            } catch (Throwable $e) {
                return ['ok' => false, 'error' => 'log write probe failed: '.$e->getMessage()];
            }
        }

        return ['ok' => true];
    }
}
