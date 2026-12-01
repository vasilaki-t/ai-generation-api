<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_generation_endpoints_require_a_token(): void
    {
        $this->getJson('/api/v1/generations')->assertUnauthorized();
        $this->postJson('/api/v1/generations', ['type' => 'text', 'prompt' => 'Hi'])->assertUnauthorized();
        $this->getJson('/api/v1/generations/1')->assertUnauthorized();
    }
}
