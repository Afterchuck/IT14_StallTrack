<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_reports_ok_when_the_database_is_reachable(): void
    {
        config(['app.commit' => 'abc1234']);

        $this->getJson('/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'database' => 'ok', 'commit' => 'abc1234']);
    }

    public function test_health_returns_service_unavailable_when_the_database_is_down(): void
    {
        DB::shouldReceive('select')->once()->with('select 1')->andThrow(new RuntimeException('Connection refused'));

        $this->getJson('/health')
            ->assertServiceUnavailable()
            ->assertJson(['status' => 'degraded', 'database' => 'error']);
    }

    public function test_health_does_not_start_a_session(): void
    {
        $this->get('/health')->assertOk()->assertCookieMissing(config('session.cookie'));
    }

    public function test_laravel_up_route_is_still_available(): void
    {
        $this->get('/up')->assertOk();
    }
}
