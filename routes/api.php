<?php

use App\Http\Controllers\Api\V1\GenerationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('generations', [GenerationController::class, 'index']);
    Route::post('generations', [GenerationController::class, 'store'])->middleware('throttle:generations');
    Route::get('generations/{id}', [GenerationController::class, 'show'])->whereNumber('id');
});
