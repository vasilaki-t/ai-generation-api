<?php

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Enums\GenerationType;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Generation>
 */
class GenerationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => GenerationType::Text,
            'model' => 'gpt-4o-mini',
            'prompt' => fake()->sentence(),
            'request_hash' => hash('sha256', fake()->uuid()),
            'status' => GenerationStatus::Pending,
        ];
    }

    public function status(GenerationStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
