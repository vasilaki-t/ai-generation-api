<?php

namespace Tests\Feature;

use App\Ai\GenerationProvider;
use App\Ai\ProviderException;
use App\Enums\GenerationStatus;
use App\Jobs\ProcessGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GenerationApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->user = Sanctum::actingAs(User::factory()->create());
    }

    public function test_it_creates_a_generation_and_queues_processing(): void
    {
        $response = $this->postJson('/api/v1/generations', [
            'type' => 'text',
            'prompt' => 'Write a haiku about queues',
        ]);

        $response->assertAccepted()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.model', 'gpt-4o-mini');

        $id = $response->json('data.id');
        $this->assertDatabaseHas('generations', ['id' => $id, 'user_id' => $this->user->id]);
        Queue::assertPushed(ProcessGeneration::class, fn (ProcessGeneration $job) => $job->generationId === $id);
    }

    public function test_it_rejects_unknown_models(): void
    {
        $this->postJson('/api/v1/generations', ['type' => 'text', 'prompt' => 'Hi', 'model' => 'unknown'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('model');

        Queue::assertNothingPushed();
    }

    public function test_it_returns_service_unavailable_when_models_cannot_be_loaded(): void
    {
        $this->mock(GenerationProvider::class)
            ->shouldReceive('models')
            ->andThrow(ProviderException::temporary('OpenAI request timed out.'));

        $this->postJson('/api/v1/generations', ['type' => 'text', 'prompt' => 'Hi'])
            ->assertServiceUnavailable();
    }

    public function test_repeated_request_with_same_idempotency_key_returns_the_original_generation(): void
    {
        $payload = ['type' => 'image', 'prompt' => 'A lighthouse at dusk'];
        $headers = ['Idempotency-Key' => 'b7f3c2a4-1d2e-4f6a-9b8c-0d1e2f3a4b5c'];

        $first = $this->postJson('/api/v1/generations', $payload, $headers)->assertAccepted();
        $second = $this->postJson('/api/v1/generations', $payload, $headers)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('generations', 1);
        Queue::assertPushedTimes(ProcessGeneration::class, 1);
    }

    public function test_idempotency_key_cannot_be_reused_with_a_different_payload(): void
    {
        $headers = ['Idempotency-Key' => 'key-1'];

        $this->postJson('/api/v1/generations', ['type' => 'text', 'prompt' => 'First'], $headers)->assertAccepted();
        $this->postJson('/api/v1/generations', ['type' => 'text', 'prompt' => 'Second'], $headers)->assertConflict();

        $this->assertDatabaseCount('generations', 1);
    }

    public function test_idempotency_keys_are_scoped_per_user(): void
    {
        Generation::factory()->create(['idempotency_key' => 'shared-key']);

        $this->postJson('/api/v1/generations', ['type' => 'text', 'prompt' => 'Hello'], ['Idempotency-Key' => 'shared-key'])
            ->assertAccepted();

        $this->assertDatabaseCount('generations', 2);
    }

    public function test_it_shows_own_generation_with_output(): void
    {
        $generation = Generation::factory()->for($this->user)->create([
            'status' => GenerationStatus::Completed,
            'output' => 'Done',
        ]);

        $this->getJson("/api/v1/generations/{$generation->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.output', 'Done');
    }

    public function test_it_hides_generations_of_other_users(): void
    {
        $foreign = Generation::factory()->create();

        $this->getJson("/api/v1/generations/{$foreign->id}")
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not found.']);
    }

    public function test_history_is_paginated_filtered_and_limited_to_the_current_user(): void
    {
        Generation::factory()->for($this->user)->count(3)->status(GenerationStatus::Completed)->create();
        Generation::factory()->for($this->user)->status(GenerationStatus::Failed)->create();
        Generation::factory()->status(GenerationStatus::Completed)->create();

        $response = $this->getJson('/api/v1/generations?status=completed&per_page=2')->assertOk();

        $response->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.output');
        $this->assertNotNull($response->json('meta.next_cursor'));

        $next = $this->getJson('/api/v1/generations?status=completed&per_page=2&cursor='.$response->json('meta.next_cursor'));
        $next->assertJsonCount(1, 'data');
        $this->assertNull($next->json('meta.next_cursor'));
    }
}
