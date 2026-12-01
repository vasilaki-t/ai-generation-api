<?php

namespace App\Http\Requests;

use App\Enums\GenerationType;
use App\Services\GenerationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreGenerationRequest extends FormRequest
{
    public function rules(GenerationService $service): array
    {
        return [
            'type' => ['required', Rule::enum(GenerationType::class)],
            'prompt' => ['required', 'string', 'max:4000'],
            'model' => ['nullable', 'string', Rule::in($service->availableModels())],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }
}
