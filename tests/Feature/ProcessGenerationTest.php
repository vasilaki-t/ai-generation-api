<?php

namespace Tests\Feature;

use App\Ai\GenerationProvider;
use App\Ai\ProviderException;
use App\Enums\GenerationStatus;
use App\Enums\GenerationType;
use App\Jobs\ProcessGeneration;
use App\Models\Generation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class ProcessGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_completes_a_text_generation(): void
    {
        $generation = Generation::factory()->create(['prompt' => 'Ping']);

        $this->runJob($generation);

        $generation->refresh();
        $this->assertSame(GenerationStatus::Completed, $generation->status);
        $this->assertSame('[gpt-4o-mini] Generated response for: Ping', $generation->output);
        $this->assertSame(1, $generation->attempts);
        $this->assertNotNull($generation->completed_at);
    }

    public function test_it_completes_an_image_generation(): void
    {
        $generation = Generation::factory()->create(['type' => GenerationType::Image, 'model' => 'dall-e-3']);

        $this->runJob($generation);

        $this->assertStringStartsWith('https://', $generation->refresh()->output);
    }

    public function test_permanent_provider_error_fails_the_generation_without_retry(): void
    {
        $this->mockProvider()->shouldReceive('generate')->once()->andThrow(new ProviderException('Invalid prompt.'));
        $generation = Generation::factory()->create();

        $job = $this->runJob($generation);

        $job->assertNotReleased();
        $job->assertNotFailed();
        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('Invalid prompt.', $generation->error);
    }

    public function test_rate_limited_request_is_released_with_retry_after_delay(): void
    {
        $this->mockProvider()->shouldReceive('generate')->once()->andThrow(ProviderException::temporary('Rate limit reached.', 20));
        $generation = Generation::factory()->create();

        $this->runJob($generation)->assertReleased(20);

        $this->assertSame(GenerationStatus::Pending, $generation->refresh()->status);
    }

    public function test_temporary_error_is_rethrown_so_the_queue_retries_with_backoff(): void
    {
        $this->mockProvider()->shouldReceive('generate')->once()->andThrow(ProviderException::temporary('Timed out.'));
        $generation = Generation::factory()->create();

        try {
            $this->runJob($generation);
            $this->fail('Expected the temporary error to be rethrown.');
        } catch (ProviderException $e) {
            $this->assertTrue($e->retryable);
        }

        $this->assertSame(GenerationStatus::Pending, $generation->refresh()->status);
    }

    public function test_failed_job_marks_generation_as_failed_without_leaking_internal_errors(): void
    {
        $generation = Generation::factory()->status(GenerationStatus::Processing)->create();

        (new ProcessGeneration($generation->id))->failed(new RuntimeException('SQLSTATE secret details'));

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('Generation failed due to an internal error.', $generation->error);
    }

    public function test_finished_generation_is_not_processed_again(): void
    {
        $this->mockProvider()->shouldNotReceive('generate');
        $generation = Generation::factory()->status(GenerationStatus::Completed)->create(['output' => 'Original']);

        $this->runJob($generation);

        $generation->refresh();
        $this->assertSame('Original', $generation->output);
        $this->assertSame(0, $generation->attempts);
    }

    public function test_generation_owned_by_another_worker_is_skipped(): void
    {
        $this->mockProvider()->shouldNotReceive('generate');
        $generation = Generation::factory()->status(GenerationStatus::Processing)->create(['started_at' => now()]);

        $this->runJob($generation);

        $this->assertSame(GenerationStatus::Processing, $generation->refresh()->status);
    }

    public function test_abandoned_processing_generation_is_reclaimed(): void
    {
        $generation = Generation::factory()->status(GenerationStatus::Processing)->create([
            'started_at' => now()->subHour(),
            'attempts' => 1,
        ]);

        $this->runJob($generation);

        $generation->refresh();
        $this->assertSame(GenerationStatus::Completed, $generation->status);
        $this->assertSame(2, $generation->attempts);
    }

    private function runJob(Generation $generation): ProcessGeneration
    {
        $job = (new ProcessGeneration($generation->id))->withFakeQueueInteractions();
        $this->app->call([$job, 'handle']);

        return $job;
    }

    private function mockProvider(): MockInterface
    {
        return $this->mock(GenerationProvider::class);
    }
}
