<?php

namespace App\Http\Resources;

use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Generation
 */
final class GenerationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'model' => $this->model,
            'prompt' => $this->prompt,
            'status' => $this->status,
            'output' => $this->whenHas('output'),
            'error' => $this->error,
            'attempts' => $this->attempts,
            'created_at' => $this->created_at,
            'completed_at' => $this->completed_at,
        ];
    }
}
