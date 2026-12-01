<?php

namespace App\Ai;

use App\Enums\GenerationType;
use App\Models\Generation;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class OpenAiProvider implements GenerationProvider
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly int $timeout,
    ) {}

    public function generate(Generation $generation): string
    {
        $output = match ($generation->type) {
            GenerationType::Text => $this->call(fn (PendingRequest $http) => $http->post('chat/completions', [
                'model' => $generation->model,
                'messages' => [['role' => 'user', 'content' => $generation->prompt]],
            ]))->json('choices.0.message.content'),
            GenerationType::Image => $this->call(fn (PendingRequest $http) => $http->post('images/generations', [
                'model' => $generation->model,
                'prompt' => $generation->prompt,
                'size' => '1024x1024',
                'response_format' => 'url',
            ]))->json('data.0.url'),
        };

        if (! is_string($output) || $output === '') {
            throw new ProviderException('OpenAI returned an empty result.');
        }

        return $output;
    }

    public function models(): array
    {
        return $this->call(fn (PendingRequest $http) => $http->get('models'))
            ->collect('data')
            ->pluck('id')
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     */
    private function call(Closure $request): Response
    {
        $http = Http::baseUrl($this->baseUrl)
            ->withToken($this->apiKey)
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout($this->timeout);

        try {
            $response = $request($http);
        } catch (ConnectionException $e) {
            throw ProviderException::temporary('OpenAI request timed out.', previous: $e);
        }

        $message = $response->json('error.message') ?? "OpenAI responded with HTTP {$response->status()}.";

        if ($response->status() === 429 && $response->json('error.code') !== 'insufficient_quota') {
            throw ProviderException::temporary($message, (int) $response->header('Retry-After') ?: null);
        }

        if ($response->serverError()) {
            throw ProviderException::temporary($message);
        }

        if ($response->failed()) {
            throw new ProviderException($message);
        }

        return $response;
    }
}
