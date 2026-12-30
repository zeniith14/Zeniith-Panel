<?php

use Illuminate\Support\Facades\Route;
use Modules\Repairs\Http\Controllers\RepairController;
use Modules\Repairs\Models\Repair;

Route::model('repair', Repair::class);

Route::middleware(['web', 'auth', 'verified'])->prefix('/repairs')->name('repairs.')->group(function () {
    Route::middleware('permission:repairs.view')->group(function () {
        Route::get('/', [RepairController::class, 'index'])->name('index');
        Route::get('/{repair}', [RepairController::class, 'show'])->whereNumber('repair')->name('show');
    });
    Route::middleware('permission:repairs.manage')->group(function () {
        Route::post('/', [RepairController::class, 'store'])->name('store');
        Route::put('/{repair}', [RepairController::class, 'update'])->whereNumber('repair')->name('update');
        Route::post('/{repair}/parts', [RepairController::class, 'addPart'])->whereNumber('repair')->name('parts.store');
        Route::delete('/{repair}/parts/{part}', [RepairController::class, 'removePart'])->whereNumber(['repair', 'part'])->name('parts.destroy');
        Route::post('/{repair}/status', [RepairController::class, 'move'])->whereNumber('repair')->name('move');
    });
    Route::post('/{repair}/invoice', [RepairController::class, 'invoice'])->middleware('permission:repairs.invoice')->whereNumber('repair')->name('invoice');
});
