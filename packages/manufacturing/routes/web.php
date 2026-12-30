<?php

use Illuminate\Support\Facades\Route;
use Modules\Manufacturing\Http\Controllers\ChangeController;
use Modules\Manufacturing\Http\Controllers\ManufacturingController;
use Modules\Manufacturing\Models\Change;
use Modules\Manufacturing\Models\Production;

Route::model('production', Production::class);
Route::model('change', Change::class);

Route::middleware(['web', 'auth', 'verified', 'permission:manufacturing.view'])->prefix('/manufacturing')->name('manufacturing.')->group(function () {
    Route::get('/', [ManufacturingController::class, 'index'])->name('index');
    Route::get('/orders/{production}', [ManufacturingController::class, 'show'])->whereNumber('production')->name('show');

    Route::middleware('permission:manufacturing.produce')->group(function () {
        Route::post('/orders', [ManufacturingController::class, 'store'])->name('store');
        Route::post('/orders/{production}', [ManufacturingController::class, 'move'])->whereNumber('production')->name('move');
        Route::post('/orders/{production}/steps/{step}', [ManufacturingController::class, 'step'])->whereNumber(['production', 'step'])->name('step');
    });
    Route::get('/changes', [ChangeController::class, 'index'])->name('changes.index');
    Route::post('/changes', [ChangeController::class, 'store'])->middleware('permission:manufacturing.produce')->name('changes.store');
    Route::post('/changes/{change}', [ChangeController::class, 'decide'])->middleware('permission:manufacturing.manage')->whereNumber('change')->name('changes.decide');
    Route::post('/boms', [ManufacturingController::class, 'bom'])->middleware('permission:manufacturing.manage')->name('boms.store');
});
