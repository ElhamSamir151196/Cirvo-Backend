<?php

use App\Modules\Admission\Http\Controllers\Api\V1\EntryRequestController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'organization'])->whereUuid('entry')->group(function (): void {
    Route::middleware('can:office.enter')->group(function (): void {
        Route::post('workspaces/{workspace:slug}/rooms/{room:slug}/entry-requests', [EntryRequestController::class, 'store'])
            ->scopeBindings()->middleware('throttle:entry-requests')->name('entry-requests.store');
        Route::get('entry-requests/{entry}', [EntryRequestController::class, 'show'])->name('entry-requests.show');
        Route::delete('entry-requests/{entry}', [EntryRequestController::class, 'destroy'])->name('entry-requests.destroy');
    });

    Route::middleware('can:rooms.manage')->group(function (): void {
        Route::get('entry-requests', [EntryRequestController::class, 'index'])->name('entry-requests.index');
        Route::post('entry-requests/{entry}/approve', [EntryRequestController::class, 'approve'])->name('entry-requests.approve');
        Route::post('entry-requests/{entry}/deny', [EntryRequestController::class, 'deny'])->name('entry-requests.deny');
    });
});
