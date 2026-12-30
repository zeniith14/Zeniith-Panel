<?php

use Illuminate\Support\Facades\Route;
use Modules\Attendance\Http\Controllers\AttendanceController;
use Modules\Attendance\Models\Attendance;

Route::model('attendance', Attendance::class);

Route::middleware(['web', 'auth', 'verified'])->prefix('/attendance')->name('attendance.')->group(function () {
    Route::get('/', [AttendanceController::class, 'index'])->middleware('permission:attendance.use|attendance.view')->name('index');
    Route::post('/toggle', [AttendanceController::class, 'toggle'])->middleware('permission:attendance.use')->name('toggle');
    Route::get('/export', [AttendanceController::class, 'export'])->middleware('permission:attendance.view')->name('export');
    Route::get('/payroll', [AttendanceController::class, 'payroll'])->middleware('permission:attendance.view')->name('payroll');
    Route::middleware('permission:attendance.manage')->group(function () {
        Route::post('/', [AttendanceController::class, 'store'])->name('store');
        Route::put('/{attendance}', [AttendanceController::class, 'update'])->whereNumber('attendance')->name('update');
        Route::delete('/{attendance}', [AttendanceController::class, 'destroy'])->whereNumber('attendance')->name('destroy');
    });
});
