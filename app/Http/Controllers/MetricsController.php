<?php

namespace App\Http\Controllers;

use App\Services\MetricsService;
use Illuminate\Http\Response;
use Prometheus\RenderTextFormat;
use Throwable;

/**
 * Prometheus text exposition. Reachable from the private network only (see the
 * RejectExternalMetrics middleware and the edge nginx configuration).
 */
class MetricsController extends Controller
{
    public function __invoke(MetricsService $metrics): Response
    {
        try {
            $body = $metrics->render();
        } catch (Throwable $e) {
            report($e);

            return response('# metrics unavailable'."\n", 503, [
                'Content-Type' => RenderTextFormat::MIME_TYPE,
            ]);
        }

        return response($body, 200, [
            'Content-Type' => RenderTextFormat::MIME_TYPE,
            'Cache-Control' => 'no-store',
        ]);
    }
}
