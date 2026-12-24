<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_reports_application_and_database_status(): void
    {
        $response = $this->getJson('/health');

        $response->assertOk()
            ->assertJson([
                'status' => 'ok',
                'app' => config('app.name'),
                'database' => 'ok',
            ])
            ->assertJsonStructure([
                'status',
                'app',
                'database',
                'time_utc',
            ]);
    }
}
