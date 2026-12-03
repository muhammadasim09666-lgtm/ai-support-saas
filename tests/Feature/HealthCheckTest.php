<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_returns_200_without_debug_info(): void
    {
        // Day 27 — /up is the hosting health-check path (Render
        // healthCheckPath). It must answer 200 with no exception,
        // trace, or config detail, whatever APP_DEBUG is.
        $response = $this->get('/up');

        $response->assertOk();
        $response->assertSee('Application up');
        $response->assertDontSee('Exception');
        $response->assertDontSee('Stack trace');
        $response->assertDontSee('APP_KEY');
    }
}
