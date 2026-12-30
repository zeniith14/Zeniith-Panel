<?php

use Illuminate\Support\Facades\Route;
use Modules\Planning\Http\Controllers\PlanningController;
use Modules\Planning\Models\Shift;

Route::model('shift', Shift::class);

Route::middleware(['web', 'auth', 'verified', 'permission:planning.view'])->prefix('/planning')->name('planning.')->group(function (): void {
    Route::get('/', [PlanningController::class, 'index'])->name('index');

    Route::middleware('permission:planning.edit')->group(function (): void {
        Route::post('/shifts', [PlanningController::class, 'store'])->name('shifts.store');
        Route::post('/notify', [PlanningController::class, 'notify'])->name('notify');
        Route::post('/copy', [PlanningController::class, 'copy'])->name('copy');
        Route::delete('/shifts/{shift}', [PlanningController::class, 'destroy'])->whereNumber('shift')->name('shifts.destroy');
    });
});
