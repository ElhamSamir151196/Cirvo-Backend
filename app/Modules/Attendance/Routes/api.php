<?php

use App\Modules\Attendance\Http\Controllers\Api\V1\AttendanceController;
use App\Modules\Attendance\Http\Controllers\Api\V1\CorrectionRequestController;
use App\Modules\Attendance\Http\Controllers\Api\V1\MyAttendanceController;
use App\Modules\Attendance\Http\Controllers\Api\V1\PresenceController;
use Illuminate\Support\Facades\Route;

// Tenant routes. Records and requests are bound by uuid inside the current organization: another company's id is a 404.
Route::middleware(['auth:sanctum', 'organization'])->group(function (): void {
    Route::post('attendance/presence', [PresenceController::class, 'store'])->middleware(['can:office.enter', 'throttle:presence'])->name('attendance.presence');

    Route::get('my/attendance', [MyAttendanceController::class, 'month'])->middleware('can:attendance.view_own')->name('my.attendance');

    Route::middleware('can:attendance.view_students')->group(function (): void {
        Route::get('attendance/students', [MyAttendanceController::class, 'students'])->name('attendance.students');
        Route::post('attendance/records/{record}/correction-requests', [CorrectionRequestController::class, 'store'])->name('attendance.correction-requests.store');
    });

    Route::get('attendance/export', [AttendanceController::class, 'export'])->middleware('can:reports.export')->name('attendance.export');

    Route::middleware('can:attendance.adjust')->group(function (): void {
        Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('attendance/records/{record}', [AttendanceController::class, 'show'])->name('attendance.records.show');
        Route::post('attendance/records/{record}/adjust', [AttendanceController::class, 'adjust'])->name('attendance.records.adjust');

        Route::get('attendance/correction-requests', [CorrectionRequestController::class, 'index'])->name('attendance.correction-requests.index');
        Route::post('attendance/correction-requests/{correctionRequest}/approve', [CorrectionRequestController::class, 'approve'])->name('attendance.correction-requests.approve');
        Route::post('attendance/correction-requests/{correctionRequest}/reject', [CorrectionRequestController::class, 'reject'])->name('attendance.correction-requests.reject');
    });
});
