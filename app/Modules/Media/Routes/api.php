<?php

use App\Modules\Media\Http\Controllers\Api\V1\InternalMediaController;
use App\Modules\Media\Http\Controllers\Api\V1\MediaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'organization', 'can:office.enter'])->group(function (): void {
    Route::post('media/token', [MediaController::class, 'token'])->middleware('throttle:media-token')->name('media.token');
});

// World server only (shared service key).
Route::middleware('world.service')->prefix('internal/world')->as('internal.world.')->group(function (): void {
    Route::post('media/left', [InternalMediaController::class, 'left'])->name('media.left');
});
