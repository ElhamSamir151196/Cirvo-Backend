<?php

use App\Modules\Member\Http\Controllers\Api\V1\InvitationController;
use App\Modules\Member\Http\Controllers\Api\V1\InvitationLinkController;
use App\Modules\Member\Http\Controllers\Api\V1\MemberController;
use App\Modules\Member\Http\Controllers\Api\V1\TeamController;
use Illuminate\Support\Facades\Route;

// Public: the SMS invitation link.
Route::prefix('invitation-links/{token}')->where(['token' => '[A-Za-z0-9]{48}'])->group(function (): void {
    Route::get('/', [InvitationLinkController::class, 'show'])
        ->middleware('throttle:invitation-link')->name('invitation-links.show');
    Route::post('accept', [InvitationLinkController::class, 'accept'])
        ->middleware('throttle:invitation-accept')->name('invitation-links.accept');
});

// Tenant: everything below runs inside the organization picked by the "organization" middleware.
Route::middleware(['auth:sanctum', 'organization'])->whereUuid(['member', 'invitation'])->group(function (): void {
    Route::middleware('can:members.view')->group(function (): void {
        Route::get('members', [MemberController::class, 'index'])->name('members.index');
        Route::get('members/{member}', [MemberController::class, 'show'])->name('members.show');
        Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
    });

    Route::middleware('can:members.manage')->group(function (): void {
        Route::post('members', [MemberController::class, 'store'])->middleware('throttle:member-create')->name('members.store');
        Route::patch('members/{member}', [MemberController::class, 'update'])->name('members.update');
        Route::delete('members/{member}', [MemberController::class, 'destroy'])->name('members.destroy');
        Route::post('members/{member}/suspend', [MemberController::class, 'suspend'])->name('members.suspend');
        Route::post('members/{member}/reactivate', [MemberController::class, 'reactivate'])->name('members.reactivate');
        Route::delete('members/{member}/sessions', [MemberController::class, 'revokeSessions'])->name('members.sessions.destroy');

        Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
        Route::patch('teams/{team:slug}', [TeamController::class, 'update'])->name('teams.update');
        Route::delete('teams/{team:slug}', [TeamController::class, 'destroy'])->name('teams.destroy');

        Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
        Route::post('invitations', [InvitationController::class, 'store'])
            ->middleware('throttle:member-invites')->name('invitations.store');
        Route::post('invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('invitations.resend');
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
    });
});
