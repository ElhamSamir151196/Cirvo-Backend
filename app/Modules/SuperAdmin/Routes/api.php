<?php

use App\Modules\SuperAdmin\Http\Controllers\Api\V1\OrganizationReviewController;
use Illuminate\Support\Facades\Route;

/*
| /api/v1/platform/*  — platform operator (super admin) only.
*/

Route::prefix('platform')->as('platform.')->middleware(['auth:sanctum', 'super_admin'])->group(function (): void {
    Route::get('organizations', [OrganizationReviewController::class, 'index'])->name('organizations.index');
    Route::get('organizations/{organization:slug}', [OrganizationReviewController::class, 'show'])->name('organizations.show');
    Route::post('organizations/{organization:slug}/approve', [OrganizationReviewController::class, 'approve'])->name('organizations.approve');
    Route::post('organizations/{organization:slug}/reject', [OrganizationReviewController::class, 'reject'])->name('organizations.reject');
});
