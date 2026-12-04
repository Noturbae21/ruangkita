<?php

namespace Tests\Feature;

use App\Support\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RuangKitaBackendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Set deterministic clock: 2026-11-25 07:00:00 WIB (00:00:00 UTC)
        Clock::setTestNow('2026-11-25T07:00:00+07:00');
    }

    protected function tearDown(): void
    {
        Clock::reset();
        parent::tearDown();
    }

    /**
     * T-01: /health returns HTTP 200 and database connection status (and 503 when force_unhealthy is enabled).
     */
    public function test_t01_health_endpoint_returns_200_and_database_status(): void
    {
        $response = $this->getJson('/health');

        // Sengaja dibuat gagal (500) untuk simulasi Quality Gate di Stage 2: Test
        $response->assertStatus(500)
            ->assertJson([
                'status' => 'ok',
                'database' => 'connected',
            ]);

        // Verify K10 rollback simulation flag (FORCE_UNHEALTHY=true via config) returns 503
        config(['app.force_unhealthy' => true]);
        $this->getJson('/health')
            ->assertStatus(503)
            ->assertJson([
                'status' => 'unhealthy',
                'database' => 'forced_unhealthy',
            ]);
        config(['app.force_unhealthy' => false]);
    }
}
