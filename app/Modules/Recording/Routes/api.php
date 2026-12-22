<?php

use App\Modules\Recording\Http\Controllers\Api\V1\DriveController;
use App\Modules\Recording\Http\Controllers\Api\V1\RecordingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'organization'])->whereUuid('recording')->group(function (): void {
    Route::middleware('can:recordings.view')->group(function (): void {
        Route::get('recordings', [RecordingController::class, 'index'])->name('recordings.index');
        Route::get('drive', [DriveController::class, 'show'])->name('drive.show');
    });

    Route::middleware(['can:recordings.create', 'throttle:recordings'])->group(function (): void {
        Route::post('recordings', [RecordingController::class, 'store'])->name('recordings.store');
        Route::post('recordings/{recording}/finish', [RecordingController::class, 'finish'])->name('recordings.finish');
        Route::patch('recordings/{recording}/progress', [RecordingController::class, 'progress'])->name('recordings.progress');
        Route::post('recordings/{recording}/upload', [RecordingController::class, 'upload'])->name('recordings.upload');
    });

    Route::middleware('can:settings.manage')->group(function (): void {
        Route::post('drive/connect', [DriveController::class, 'connect'])->name('drive.connect');
        Route::post('drive/callback', [DriveController::class, 'callback'])->name('drive.callback');
        Route::patch('drive', [DriveController::class, 'update'])->name('drive.update');
        Route::delete('drive', [DriveController::class, 'destroy'])->name('drive.destroy');
    });
});
