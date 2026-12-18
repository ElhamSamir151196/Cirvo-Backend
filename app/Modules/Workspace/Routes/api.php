<?php

use App\Modules\Workspace\Http\Controllers\Api\V1\RoomController;
use App\Modules\Workspace\Http\Controllers\Api\V1\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Tenant routes. {workspace} is bound by slug inside the current organization (OrganizationScope),
// and {room} by slug inside that workspace (scoped bindings) — another company's slug is a 404.
Route::middleware(['auth:sanctum', 'organization'])->scopeBindings()->group(function (): void {
    Route::middleware('can:office.enter')->group(function (): void {
        Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
        Route::get('workspaces/{workspace:slug}', [WorkspaceController::class, 'show'])->name('workspaces.show');
        Route::get('workspaces/{workspace:slug}/map', [WorkspaceController::class, 'map'])->name('workspaces.map');
        Route::get('workspaces/{workspace:slug}/rooms', [RoomController::class, 'index'])->name('rooms.index');
        Route::get('workspaces/{workspace:slug}/rooms/{room:slug}', [RoomController::class, 'show'])->name('rooms.show');
    });

    Route::middleware('can:workspaces.manage')->group(function (): void {
        Route::post('workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
        Route::patch('workspaces/{workspace:slug}', [WorkspaceController::class, 'update'])->name('workspaces.update');
        Route::delete('workspaces/{workspace:slug}', [WorkspaceController::class, 'destroy'])->name('workspaces.destroy');
        Route::put('workspaces/{workspace:slug}/map', [WorkspaceController::class, 'updateMap'])->name('workspaces.map.update');
    });

    Route::middleware('can:rooms.manage')->prefix('workspaces/{workspace:slug}/rooms')->group(function (): void {
        Route::post('/', [RoomController::class, 'store'])->name('rooms.store');
        Route::patch('{room:slug}', [RoomController::class, 'update'])->name('rooms.update');
        Route::put('{room:slug}/rules', [RoomController::class, 'updateRules'])->name('rooms.rules.update');
        Route::put('{room:slug}/members', [RoomController::class, 'syncMembers'])->name('rooms.members.update');
        Route::delete('{room:slug}', [RoomController::class, 'destroy'])->name('rooms.destroy');
    });
});
