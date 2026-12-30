<?php

use Illuminate\Support\Facades\Route;
use Modules\Pos\Http\Controllers\PosController;
use Modules\Pos\Models\Register;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\Session;

Route::model('posRegister', Register::class);
Route::model('posSession', Session::class);
Route::model('posSale', Sale::class);

Route::middleware(['web', 'auth', 'verified', 'permission:pos.sell|pos.manage'])->prefix('/pos')->name('pos.')->group(function () {
    Route::get('/', [PosController::class, 'index'])->name('index');
    Route::get('/receipts/{posSale}', [PosController::class, 'receipt'])->whereNumber('posSale')->name('receipt');

    Route::middleware('permission:pos.sell')->group(function () {
        Route::post('/registers/{posRegister}/open', [PosController::class, 'open'])->whereNumber('posRegister')->name('open');
        Route::get('/sessions/{posSession}', [PosController::class, 'sell'])->whereNumber('posSession')->name('sell');
        Route::post('/sessions/{posSession}/sale', [PosController::class, 'sale'])->whereNumber('posSession')->name('sale');
        Route::post('/sessions/{posSession}/close', [PosController::class, 'close'])->whereNumber('posSession')->name('close');
    });

    Route::middleware('permission:pos.manage')->group(function () {
        Route::post('/registers', [PosController::class, 'register'])->name('registers.store');
        Route::put('/registers/{posRegister}', [PosController::class, 'register'])->whereNumber('posRegister')->name('registers.update');
    });
});
