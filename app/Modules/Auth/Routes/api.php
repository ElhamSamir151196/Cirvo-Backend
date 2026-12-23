<?php

use App\Modules\Auth\Http\Controllers\Api\V1\AuthenticatedSessionController;
use App\Modules\Auth\Http\Controllers\Api\V1\PasswordController;
use App\Modules\Auth\Http\Controllers\Api\V1\PasswordResetController;
use App\Modules\Auth\Http\Controllers\Api\V1\RegisterCompanyController;
use App\Modules\Auth\Http\Controllers\Api\V1\SessionController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1/auth/*  — rate limiters are defined in AuthServiceProvider.
*/

Route::prefix('auth')->as('auth.')->group(function (): void {
    Route::post('register-company', RegisterCompanyController::class)
        ->middleware('throttle:auth-register')->name('register-company');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth-login')->name('login');

    Route::post('password/forgot', [PasswordResetController::class, 'send'])
        ->middleware('throttle:auth-otp')->name('password.forgot');

    Route::post('password/reset', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:auth-otp-verify')->name('password.reset');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('me', [AuthenticatedSessionController::class, 'show'])->name('me');
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

        Route::put('password', [PasswordController::class, 'update'])->middleware('throttle:auth-password')->name('password.update');

        Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::delete('sessions', [SessionController::class, 'destroyOthers'])->name('sessions.destroy-others');
        Route::delete('sessions/{session}', [SessionController::class, 'destroy'])
            ->whereUuid('session')->name('sessions.destroy');
    });
});
