<?php

use App\Modules\Audit\Http\Controllers\Api\V1\AuditLogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'organization', 'can:audit.view'])->group(function (): void {
    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});
