<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

final class IdempotencyKeyReused extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => 'The Idempotency-Key has already been used with a different request payload.',
        ], 409);
    }
}
