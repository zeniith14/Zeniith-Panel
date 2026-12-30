<?php

use Illuminate\Support\Facades\Route;
use Modules\Lunch\Http\Controllers\LunchController;
use Modules\Lunch\Models\Dish;

Route::model('lunchDish', Dish::class);

Route::middleware(['web', 'auth', 'verified', 'permission:lunch.order'])->prefix('/lunch')->name('lunch.')->group(function () {
    Route::get('/', [LunchController::class, 'index'])->name('index');
    Route::post('/dishes/{lunchDish}/order', [LunchController::class, 'order'])->whereNumber('lunchDish')->name('order');
    Route::post('/dishes', [LunchController::class, 'dish'])->middleware('permission:lunch.manage')->name('dishes.store');
});
