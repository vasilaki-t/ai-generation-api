<?php

namespace Tests\Feature;

use App\Ai\OpenAiProvider;
use App\Ai\ProviderException;
use App\Enums\GenerationType;
use App\Models\Generation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OpenAiProviderTest extends TestCase
{
    public function test_it_returns_chat_completion_content(): void
    {
        Http::fake(['*/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'Hello']]]])]);

        $this->assertSame('Hello', $this->provider()->generate($this->generation()));

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-key')
            && $request['model'] === 'gpt-4o-mini');
    }

    #[DataProvider('errorResponses')]
    public function test_it_classifies_errors(int $status, array $body, array $headers, bool $retryable, ?int $retryAfter): void
    {
        Http::fake(['*' => Http::response($body, $status, $headers)]);

        try {
            $this->provider()->generate($this->generation());
            $this->fail('Expected ProviderException.');
        } catch (ProviderException $e) {
            $this->assertSame($retryable, $e->retryable);
            $this->assertSame($retryAfter, $e->retryAfter);
        }
    }

    public static function errorResponses(): array
    {
        return [
            'rate limit' => [429, ['error' => ['code' => 'rate_limit_exceeded']], ['Retry-After' => '7'], true, 7],
            'quota exhausted' => [429, ['error' => ['code' => 'insufficient_quota']], [], false, null],
            'server error' => [503, [], [], true, null],
            'bad request' => [400, ['error' => ['message' => 'Invalid model']], [], false, null],
        ];
    }

    public function test_timeouts_are_retryable(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28'));

        $this->expectExceptionObject(ProviderException::temporary('OpenAI request timed out.'));

        $this->provider()->generate($this->generation());
    }

    private function provider(): OpenAiProvider
    {
        return new OpenAiProvider('test-key', 'https://api.openai.test/v1', 5);
    }

    private function generation(): Generation
    {
        return new Generation(['type' => GenerationType::Text, 'model' => 'gpt-4o-mini', 'prompt' => 'Hi']);
    }
}
