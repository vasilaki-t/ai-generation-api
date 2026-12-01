<?php

namespace App\Providers;

use App\Ai\FakeProvider;
use App\Ai\GenerationProvider;
use App\Ai\OpenAiProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GenerationProvider::class, fn (): GenerationProvider => match (config('services.ai.provider')) {
            'fake' => new FakeProvider,
            'openai' => new OpenAiProvider(
                (string) config('services.openai.key'),
                config('services.openai.base_url'),
                (int) config('services.openai.timeout'),
            ),
            default => throw new InvalidArgumentException('Unsupported AI provider: '.config('services.ai.provider')),
        });
    }

    public function boot(): void
    {
        RateLimiter::for('generations', fn (Request $request) => Limit::perMinute(30)->by($request->user()->id));
    }
}
