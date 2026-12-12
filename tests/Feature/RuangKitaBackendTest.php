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

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'ok',
                'database' => 'connected',
            ])
            ->assertJsonStructure([
                'status',
                'database',
                'environment',
                'version',
                'timestamp',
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

    /**
     * T-02: Landing page displays version in footer and shows staging banner only in staging environment.
     */
    public function test_t02_landing_page_renders_version_and_staging_banner(): void
    {
        config(['app.version' => 'v2.0.0']);

        $this->get('/')
            ->assertStatus(200)
            ->assertSee('v2.0.0')
            ->assertDontSee('STAGING ENVIRONMENT');

        $this->app['env'] = 'staging';

        $this->get('/')
            ->assertStatus(200)
            ->assertSee('STAGING ENVIRONMENT')
            ->assertSee('v2.0.0');
    }
}
