<?php

use App\Modules\AccessLink\Http\Controllers\Api\V1\AccessLinkController;
use App\Modules\AccessLink\Http\Controllers\Api\V1\GuestLinkController;
use App\Modules\AccessLink\Http\Controllers\Api\V1\GuestOfficeController;
use App\Modules\AccessLink\Http\Controllers\Api\V1\PasswordlessLinkController;
use App\Modules\AccessLink\Http\Controllers\Api\V1\PrivateLinkController;
use App\Modules\AccessLink\Models\AccessLink;
use Illuminate\Support\Facades\Route;

$token = '[A-Za-z0-9]{'.AccessLink::TOKEN_LENGTH.'}';

// Public: guest links (no account).
Route::prefix('guest-links/{token}')->where(['token' => $token])->group(function (): void {
    Route::get('/', [GuestLinkController::class, 'show'])->middleware('throttle:link-preview')->name('guest-links.show');
    Route::post('join', [GuestLinkController::class, 'join'])->middleware('throttle:guest-join')->name('guest-links.join');
});

// Guests (`X-Guest-Token`): their session, and the office once a host let them in.
Route::prefix('guest-session')->as('guest-session.')->middleware('throttle:guest-session')->group(function (): void {
    Route::get('/', [GuestLinkController::class, 'current'])->name('show');
    Route::get('world', [GuestOfficeController::class, 'show'])->name('world');
    Route::post('world/ticket', [GuestOfficeController::class, 'ticket'])->name('world.ticket');
    Route::post('media/token', [GuestOfficeController::class, 'mediaToken'])->name('media.token');
});

// Public: passwordless sign-in.
Route::post('passwordless-links/{token}/consume', [PasswordlessLinkController::class, 'consume'])
    ->where(['token' => $token])->middleware('throttle:passwordless-consume')->name('passwordless-links.consume');

// Signed in (any organization): where a private link points. Membership is checked by the action.
Route::get('private-links/{code}', [PrivateLinkController::class, 'show'])
    ->where(['code' => '[a-z0-9]{'.AccessLink::CODE_LENGTH.'}'])
    ->middleware(['auth:sanctum', 'throttle:link-preview'])->name('private-links.show');

// Tenant: managing links.
Route::middleware(['auth:sanctum', 'organization', 'can:access_links.manage'])
    ->whereUuid(['accessLink', 'guest'])->scopeBindings()->group(function (): void {
        Route::get('access-links', [AccessLinkController::class, 'index'])->name('access-links.index');
        Route::post('access-links', [AccessLinkController::class, 'store'])->middleware('throttle:link-create')->name('access-links.store');
        Route::delete('access-links/{accessLink}', [AccessLinkController::class, 'destroy'])->name('access-links.destroy');
        Route::get('access-links/{accessLink}/guests', [AccessLinkController::class, 'guests'])->name('access-links.guests.index');
        Route::post('access-links/{accessLink}/guests/{guest}/approve', [AccessLinkController::class, 'approveGuest'])->name('access-links.guests.approve');
        Route::post('access-links/{accessLink}/guests/{guest}/deny', [AccessLinkController::class, 'denyGuest'])->name('access-links.guests.deny');
    });
