<?php

use Illuminate\Support\Facades\Route;
use Modules\Rental\Http\Controllers\RentalController;
use Modules\Rental\Models\Asset;
use Modules\Rental\Models\Rental;

Route::model('rental', Rental::class);
Route::model('rentalAsset', Asset::class);

Route::middleware(['web', 'auth', 'verified', 'permission:rental.view'])->prefix('/rental')->name('rental.')->group(function () {
    Route::get('/', [RentalController::class, 'index'])->name('index');

    Route::middleware('permission:rental.manage')->group(function () {
        Route::post('/', [RentalController::class, 'store'])->name('store');
        Route::post('/{rental}/move', [RentalController::class, 'move'])->whereNumber('rental')->name('move');
        Route::post('/assets', [RentalController::class, 'asset'])->name('assets.store');
        Route::put('/assets/{rentalAsset}', [RentalController::class, 'asset'])->whereNumber('rentalAsset')->name('assets.update');
    });
    Route::post('/{rental}/invoice', [RentalController::class, 'invoice'])->middleware('permission:rental.invoice')->whereNumber('rental')->name('invoice');
});
