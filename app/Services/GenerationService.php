<?php

namespace App\Services;

use App\Ai\GenerationProvider;
use App\Ai\ProviderException;
use App\Enums\GenerationType;
use App\Exceptions\IdempotencyKeyReused;
use App\Jobs\ProcessGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Repositories\GenerationRepository;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class GenerationService
{
    private const STALE_PROCESSING_SECONDS = 85;

    public function __construct(
        private readonly GenerationRepository $generations,
        private readonly GenerationProvider $provider,
    ) {}

    public function create(User $user, GenerationType $type, string $prompt, ?string $model, ?string $idempotencyKey): Generation
    {
        $attributes = [
            'type' => $type,
            'model' => $model ?? config("services.ai.default_models.{$type->value}"),
            'prompt' => $prompt,
        ];
        $attributes['request_hash'] = hash('sha256', json_encode($attributes, JSON_THROW_ON_ERROR));

        $generation = $this->generations->create($user, $attributes, $idempotencyKey);

        if (! $generation->wasRecentlyCreated && $generation->request_hash !== $attributes['request_hash']) {
            throw new IdempotencyKeyReused;
        }

        if ($generation->wasRecentlyCreated) {
            ProcessGeneration::dispatch($generation->id);
        }

        return $generation;
    }

    /**
     * @return list<string>
     */
    public function availableModels(): array
    {
        return Cache::remember(
            'generation-models:'.$this->provider::class,
            (int) config('services.ai.models_cache_ttl'),
            fn (): array => $this->provider->models(),
        );
    }

    public function process(int $generationId): void
    {
        $generation = $this->generations->claim($generationId, now()->subSeconds(self::STALE_PROCESSING_SECONDS));

        if ($generation === null) {
            return;
        }

        try {
            $output = $this->provider->generate($generation);
        } catch (Throwable $e) {
            if ($e instanceof ProviderException && ! $e->retryable) {
                $this->generations->markFailed($generation->id, $e->getMessage());

                return;
            }

            $this->generations->release($generation->id);

            throw $e;
        }

        $this->generations->markCompleted($generation->id, $output);
    }

    public function fail(int $generationId, string $error): void
    {
        $this->generations->markFailed($generationId, $error);
    }
}
