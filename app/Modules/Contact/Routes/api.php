<?php

use App\Modules\Contact\Http\Controllers\Api\V1\ContactController;
use App\Modules\Contact\Http\Controllers\Api\V1\ContactMessageController;
use Illuminate\Support\Facades\Route;

// Public website: Contact page form.
Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');

// Platform operator: the inbox.
Route::prefix('platform')->as('platform.')->middleware(['auth:sanctum', 'super_admin'])->whereUuid('contactMessage')->group(function (): void {
    Route::get('contact-messages', [ContactMessageController::class, 'index'])->name('contact-messages.index');
    Route::get('contact-messages/{contactMessage}', [ContactMessageController::class, 'show'])->name('contact-messages.show');
    Route::post('contact-messages/{contactMessage}/handle', [ContactMessageController::class, 'handle'])->name('contact-messages.handle');
});
