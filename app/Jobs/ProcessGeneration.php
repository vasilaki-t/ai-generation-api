<?php

namespace App\Jobs;

use App\Ai\ProviderException;
use App\Services\GenerationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class ProcessGeneration implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 80;

    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(public readonly int $generationId) {}

    public function handle(GenerationService $service): void
    {
        try {
            $service->process($this->generationId);
        } catch (ProviderException $e) {
            if ($e->retryAfter === null || $this->attempts() >= $this->tries) {
                throw $e;
            }

            $this->release($e->retryAfter);
        }
    }

    public function failed(Throwable $e): void
    {
        app(GenerationService::class)->fail(
            $this->generationId,
            $e instanceof ProviderException ? $e->getMessage() : 'Generation failed due to an internal error.',
        );
    }
}
