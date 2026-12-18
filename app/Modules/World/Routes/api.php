<?php

use App\Modules\World\Http\Controllers\Api\V1\InternalWorldController;
use App\Modules\World\Http\Controllers\Api\V1\WorldController;
use Illuminate\Support\Facades\Route;

// Apps: the office of a workspace (by slug, inside the current organization) and a connection ticket.
Route::middleware(['auth:sanctum', 'organization', 'can:office.enter'])->group(function (): void {
    Route::get('workspaces/{workspace:slug}/world', [WorldController::class, 'show'])->name('world.show');
    Route::post('workspaces/{workspace:slug}/world/ticket', [WorldController::class, 'ticket'])->middleware('throttle:world-ticket')->name('world.ticket');
});

// World server only (shared service key), no user session.
Route::middleware('world.service')->prefix('internal/world')->as('internal.world.')->group(function (): void {
    Route::get('workspaces/{workspace}', [InternalWorldController::class, 'workspace'])->whereUuid('workspace')->name('workspace');
    Route::post('presence', [InternalWorldController::class, 'presence'])->name('presence');
});
