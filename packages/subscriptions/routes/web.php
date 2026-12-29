<?php

use Illuminate\Support\Facades\Route;
use Modules\Subscriptions\Http\Controllers\SubscriptionController;

Route::middleware(['web', 'auth', 'verified'])->prefix('/subscriptions')->name('subscriptions.')->group(function () {
    Route::get('/', [SubscriptionController::class, 'index'])->middleware('permission:subscriptions.view')->name('index');
    Route::get('/create', [SubscriptionController::class, 'create'])->middleware('permission:subscriptions.create')->name('create');
    Route::post('/', [SubscriptionController::class, 'store'])->middleware('permission:subscriptions.create')->name('store');
    Route::get('/{subscription}', [SubscriptionController::class, 'show'])->middleware('permission:subscriptions.view')->name('show');
    Route::get('/{subscription}/edit', [SubscriptionController::class, 'edit'])->middleware('permission:subscriptions.edit')->name('edit');
    Route::put('/{subscription}', [SubscriptionController::class, 'update'])->middleware('permission:subscriptions.edit')->name('update');
    Route::post('/{subscription}/status', [SubscriptionController::class, 'transition'])->middleware('permission:subscriptions.edit')->name('transition');
    Route::delete('/{subscription}', [SubscriptionController::class, 'destroy'])->middleware('permission:subscriptions.delete')->name('destroy');
});
