<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    public function test_health_returns_the_public_json_contract(): void
    {
        $this->get('/api/v1/health')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'success' => true,
                'message' => 'Taqaddomi API is running.',
                'version' => '1.0',
            ]);
    }

    public function test_unknown_api_route_returns_json_without_an_accept_header(): void
    {
        $this->get('/api/v1/nonexistent')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'success' => false,
                'message' => 'Resource not found.',
                'code' => 'NOT_FOUND',
            ]);
    }

    public function test_api_method_errors_preserve_the_allow_header(): void
    {
        $this->post('/api/v1/health')
            ->assertStatus(405)
            ->assertHeader('Allow', 'GET, HEAD')
            ->assertJsonPath('code', 'METHOD_NOT_ALLOWED');
    }
}
