<?php

use App\Modules\Schedule\Http\Controllers\Api\V1\CalendarController;
use App\Modules\Schedule\Http\Controllers\Api\V1\ExceptionController;
use App\Modules\Schedule\Http\Controllers\Api\V1\ScheduleController;
use Illuminate\Support\Facades\Route;

// Tenant routes. Models are bound by uuid inside the current organization (OrganizationScope):
// another company's id is a 404.
Route::middleware(['auth:sanctum', 'organization'])->group(function (): void {
    Route::get('my/sessions', [CalendarController::class, 'mine'])->middleware('can:schedules.view_own')->name('my.sessions');

    Route::middleware('can:schedules.manage')->group(function (): void {
        Route::get('schedules/calendar', [CalendarController::class, 'index'])->name('schedules.calendar');
        Route::apiResource('schedules', ScheduleController::class);

        Route::post('sessions/{session}/cancel', [CalendarController::class, 'cancel'])->name('sessions.cancel');
        Route::post('sessions/{session}/restore', [CalendarController::class, 'restore'])->name('sessions.restore');

        Route::get('holidays', [ExceptionController::class, 'holidays'])->name('holidays.index');
        Route::post('holidays', [ExceptionController::class, 'storeHoliday'])->name('holidays.store');
        Route::delete('holidays/{holiday}', [ExceptionController::class, 'destroyHoliday'])->name('holidays.destroy');

        Route::get('absences', [ExceptionController::class, 'absences'])->name('absences.index');
        Route::post('absences', [ExceptionController::class, 'storeAbsence'])->name('absences.store');
        Route::delete('absences/{absence}', [ExceptionController::class, 'destroyAbsence'])->name('absences.destroy');
    });
});
