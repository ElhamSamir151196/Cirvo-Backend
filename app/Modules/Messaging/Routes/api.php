<?php

use App\Modules\Messaging\Http\Controllers\Api\V1\ConversationController;
use App\Modules\Messaging\Http\Controllers\Api\V1\MessageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'organization', 'can:messages.send'])
    ->prefix('messages')
    ->name('messages.')
    ->whereUuid(['conversation', 'message'])
    ->group(function (): void {
        Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
        Route::get('unread', [ConversationController::class, 'unread'])->name('unread');
        Route::get('people', [ConversationController::class, 'people'])->name('people');
        Route::post('direct', [ConversationController::class, 'direct'])->name('direct');
        Route::post('conversations/{conversation}/read', [ConversationController::class, 'read'])->name('conversations.read');

        Route::get('conversations/{conversation}/messages', [MessageController::class, 'index'])->name('index');
        Route::post('conversations/{conversation}/messages', [MessageController::class, 'store'])->middleware('throttle:messages')->name('store');
        Route::patch('{message}', [MessageController::class, 'update'])->middleware('throttle:messages')->name('update');
        Route::delete('{message}', [MessageController::class, 'destroy'])->name('destroy');

        Route::middleware('can:messages.manage')->group(function (): void {
            Route::post('channels', [ConversationController::class, 'store'])->name('channels.store');
            Route::patch('channels/{conversation}', [ConversationController::class, 'update'])->name('channels.update');
            Route::delete('channels/{conversation}', [ConversationController::class, 'destroy'])->name('channels.destroy');
        });
    });
