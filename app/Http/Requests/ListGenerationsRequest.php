<?php

namespace App\Http\Requests;

use App\Enums\GenerationStatus;
use App\Enums\GenerationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListGenerationsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(GenerationStatus::class)],
            'type' => ['nullable', Rule::enum(GenerationType::class)],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'cursor' => ['nullable', 'string'],
        ];
    }
}
