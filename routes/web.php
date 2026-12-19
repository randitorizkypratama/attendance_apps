<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::get('attendance/log', [AttendanceController::class, 'log'])->name('attendance.log');
    Route::get('attendance/export/{format}', [AttendanceController::class, 'export'])
        ->where('format', 'csv|xls')
        ->name('attendance.export');
    Route::post('attendance/import', [AttendanceController::class, 'import'])->name('attendance.import');
    Route::post('attendance/clock-in', [AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
    Route::post('attendance/clock-out', [AttendanceController::class, 'clockOut'])->name('attendance.clock-out');
});

require __DIR__.'/settings.php';
