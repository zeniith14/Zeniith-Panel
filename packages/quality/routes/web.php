<?php

use Illuminate\Support\Facades\Route;
use Modules\Quality\Http\Controllers\QualityController;
use Modules\Quality\Models\Check;
use Modules\Quality\Models\Point;

Route::model('qualityCheck', Check::class);
Route::model('qualityPoint', Point::class);

Route::middleware(['web', 'auth', 'verified', 'permission:quality.view'])->prefix('/quality')->name('quality.')->group(function () {
    Route::get('/', [QualityController::class, 'index'])->name('index');
    Route::post('/checks/{qualityCheck}', [QualityController::class, 'record'])->middleware('permission:quality.check')->whereNumber('qualityCheck')->name('record');

    Route::middleware('permission:quality.manage')->group(function () {
        Route::post('/points', [QualityController::class, 'point'])->name('points.store');
        Route::put('/points/{qualityPoint}', [QualityController::class, 'point'])->whereNumber('qualityPoint')->name('points.update');
    });
});
