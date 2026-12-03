<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class ApiHealthTest extends TestCase
{
    public function test_liveness_does_not_require_database_access(): void
    {
        $this->getJson('/api/v1/health/live')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_readiness_responds_when_database_is_available(): void
    {
        $this->getJson('/api/v1/health/ready')
            ->assertOk()
            ->assertExactJson(['status' => 'ready']);
    }

    public function test_ledger_requires_a_bearer_access_token(): void
    {
        $this->getJson('/api/v1/entries?from=2026-12-01&to=2026-12-02')
            ->assertUnauthorized()
            ->assertJsonPath('status', 401);
    }
}
