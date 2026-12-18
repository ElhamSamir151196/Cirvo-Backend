<?php

use App\Modules\Organization\Http\Controllers\Api\V1\OrganizationSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'organization', 'can:settings.manage'])->group(function (): void {
    Route::get('organization/settings', [OrganizationSettingsController::class, 'show'])->name('organization.settings.show');
    Route::patch('organization/settings', [OrganizationSettingsController::class, 'update'])->name('organization.settings.update');
});
