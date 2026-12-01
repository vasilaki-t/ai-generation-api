<?php

namespace App\Ai;

use App\Enums\GenerationType;
use App\Models\Generation;

final class FakeProvider implements GenerationProvider
{
    public function generate(Generation $generation): string
    {
        return match ($generation->type) {
            GenerationType::Text => "[{$generation->model}] Generated response for: {$generation->prompt}",
            GenerationType::Image => 'https://placehold.co/1024x1024.png?text='.rawurlencode(mb_substr($generation->prompt, 0, 50)),
        };
    }

    public function models(): array
    {
        return ['dall-e-3', 'gpt-4o', 'gpt-4o-mini'];
    }
}
