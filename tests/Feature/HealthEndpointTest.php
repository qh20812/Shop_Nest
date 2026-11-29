<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Operational endpoints: the deploy pipeline gates production on /health, and
 * /metrics must never be reachable from the internet.
 */
class HealthEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_reports_every_dependency(): void
    {
        $response = $this->getJson('/health');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonStructure([
                'status',
                'app',
                'environment',
                'checks' => [
                    'database' => ['ok'],
                    'cache' => ['ok'],
                    'queue' => ['ok'],
                    'storage' => ['ok'],
                ],
                'timestamp',
            ]);

        $this->assertTrue($response->json('checks.database.ok'));
        $this->assertSame('sqlite', $response->json('checks.database.driver'));
    }

    public function test_health_endpoint_is_also_available_under_the_api_prefix(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }

    public function test_metrics_endpoint_rejects_requests_that_arrive_through_the_public_proxy(): void
    {
        $this->get('/metrics', ['X-Forwarded-For' => '203.0.113.10'])
            ->assertForbidden();
    }

    public function test_metrics_endpoint_exposes_request_counter_and_latency_histogram(): void
    {
        config([
            'metrics.enabled' => true,
            'metrics.storage' => 'memory',
        ]);

        $this->get('/login')->assertOk();

        $body = $this->get('/metrics')->assertOk()->getContent();

        $this->assertStringContainsString('shopnest_http_requests_total', $body);
        $this->assertStringContainsString('shopnest_http_request_duration_seconds_bucket', $body);
        $this->assertStringContainsString('shopnest_app_up 1', $body);
        $this->assertMatchesRegularExpression('/route="login"/', $body);
    }
}
