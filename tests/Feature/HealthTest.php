<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_returns_success(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_api_health_endpoint_returns_json(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }
    public function test_schema_audit_refuses_non_mysql_connections(): void
    {
        $this->artisan('legacy:schema-audit')
            ->expectsOutput('This read-only schema audit requires a MySQL or MariaDB connection.')
            ->assertExitCode(1);
    }
}

