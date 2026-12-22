<?php

use App\Modules\Reports\Http\Controllers\Api\V1\DashboardController;
use App\Modules\Reports\Http\Controllers\Api\V1\ReportController;
use App\Modules\Reports\Http\Controllers\Api\V1\ReportScheduleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'organization'])->group(function (): void {
    Route::get('dashboard/overview', [DashboardController::class, 'overview'])->middleware('can:attendance.adjust')->name('dashboard.overview');
    Route::get('dashboard/me', [DashboardController::class, 'me'])->middleware('can:attendance.view_own')->name('dashboard.me');

    Route::get('reports/attendance', [ReportController::class, 'attendance'])->middleware('can:reports.view')->name('reports.attendance');

    Route::middleware('can:reports.export')->group(function (): void {
        Route::get('reports/attendance/export', [ReportController::class, 'export'])->name('reports.attendance.export');
        Route::get('reports/schedules', [ReportScheduleController::class, 'index'])->name('reports.schedules.index');
        Route::post('reports/schedules', [ReportScheduleController::class, 'store'])->name('reports.schedules.store');
        Route::post('reports/schedules/{schedule}/send', [ReportScheduleController::class, 'send'])->middleware('throttle:report-send')->name('reports.schedules.send');
        Route::delete('reports/schedules/{schedule}', [ReportScheduleController::class, 'destroy'])->name('reports.schedules.destroy');
    });
});
