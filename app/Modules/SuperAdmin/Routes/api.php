<?php

use App\Modules\SuperAdmin\Http\Controllers\Api\V1\OrganizationReviewController;
use App\Modules\SuperAdmin\Http\Controllers\Api\V1\PlatformAuditLogController;
use App\Modules\SuperAdmin\Http\Controllers\Api\V1\PlatformOrganizationController;
use App\Modules\SuperAdmin\Http\Controllers\Api\V1\PlatformOverviewController;
use App\Modules\SuperAdmin\Http\Controllers\Api\V1\PlatformUserController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1/platform/*  — platform operator (super admin) only.
*/

Route::prefix('platform')->as('platform.')->middleware(['auth:sanctum', 'super_admin'])->group(function (): void {
    Route::get('overview', PlatformOverviewController::class)->name('overview');

    Route::get('organizations', [OrganizationReviewController::class, 'index'])->name('organizations.index');
    Route::get('organizations/{organization:slug}', [OrganizationReviewController::class, 'show'])->name('organizations.show');
    Route::post('organizations/{organization:slug}/approve', [OrganizationReviewController::class, 'approve'])->name('organizations.approve');
    Route::post('organizations/{organization:slug}/reject', [OrganizationReviewController::class, 'reject'])->name('organizations.reject');
    Route::post('organizations/{organization:slug}/suspend', [PlatformOrganizationController::class, 'suspend'])->name('organizations.suspend');
    Route::post('organizations/{organization:slug}/reactivate', [PlatformOrganizationController::class, 'reactivate'])->name('organizations.reactivate');
    Route::get('organizations/{organization:slug}/history', [PlatformOrganizationController::class, 'history'])->name('organizations.history');

    Route::whereUuid('user')->group(function (): void {
        Route::get('users', [PlatformUserController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [PlatformUserController::class, 'show'])->name('users.show');
        Route::post('users/{user}/suspend', [PlatformUserController::class, 'suspend'])->name('users.suspend');
        Route::post('users/{user}/reactivate', [PlatformUserController::class, 'reactivate'])->name('users.reactivate');
        Route::post('users/{user}/revoke-sessions', [PlatformUserController::class, 'revokeSessions'])->name('users.revoke-sessions');
        Route::get('users/{user}/history', [PlatformUserController::class, 'history'])->name('users.history');
    });

    Route::get('audit-logs', [PlatformAuditLogController::class, 'index'])->name('audit-logs.index');
});
