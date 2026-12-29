<?php

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\Controllers\AcceptanceLinkController;
use Modules\Sales\Http\Controllers\CustomerGroupController;
use Modules\Sales\Http\Controllers\PriceListController;
use Modules\Sales\Http\Controllers\PublicAcceptanceController;

// Pagine pubbliche: senza accesso, protette dal token, dal CSRF e da un limite di richieste.
Route::middleware(['web', 'throttle:30,1'])->prefix('/accept')->name('sales.acceptance.')->group(function () {
    Route::get('/{token}', [PublicAcceptanceController::class, 'show'])->name('show');
    Route::get('/{token}/pdf', [PublicAcceptanceController::class, 'pdf'])->name('pdf');
    Route::post('/{token}', [PublicAcceptanceController::class, 'decide'])->name('decide');
});

Route::middleware(['web', 'auth', 'verified'])->prefix('/sales')->name('sales.')->group(function () {
    Route::post('/versions/{version}/links', [AcceptanceLinkController::class, 'store'])->middleware('permission:sales_links.create')->name('links.store');
    Route::delete('/links/{link}', [AcceptanceLinkController::class, 'destroy'])->middleware('permission:sales_links.revoke')->name('links.destroy');

    Route::get('/price-lists', [PriceListController::class, 'index'])->middleware('permission:price_lists.view')->name('price-lists.index');
    Route::middleware('permission:price_lists.edit')->group(function () {
        Route::post('/price-lists', [PriceListController::class, 'store'])->name('price-lists.store');
        Route::get('/price-lists/{priceList}', [PriceListController::class, 'edit'])->name('price-lists.edit');
        Route::put('/price-lists/{priceList}', [PriceListController::class, 'update'])->name('price-lists.update');
        Route::delete('/price-lists/{priceList}', [PriceListController::class, 'destroy'])->name('price-lists.destroy');
        Route::post('/price-lists/{priceList}/items', [PriceListController::class, 'storeItem'])->name('price-lists.items.store');
        Route::delete('/price-lists/{priceList}/items/{item}', [PriceListController::class, 'destroyItem'])->scopeBindings()->name('price-lists.items.destroy');

        Route::post('/groups', [CustomerGroupController::class, 'store'])->name('groups.store');
        Route::put('/groups/{group}', [CustomerGroupController::class, 'update'])->name('groups.update');
        Route::delete('/groups/{group}', [CustomerGroupController::class, 'destroy'])->name('groups.destroy');
    });
});
