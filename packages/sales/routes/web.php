<?php

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\Controllers\AcceptanceLinkController;
use Modules\Sales\Http\Controllers\CustomerGroupController;
use Modules\Sales\Http\Controllers\OrderController;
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
    Route::post('/versions/{version}/send', [AcceptanceLinkController::class, 'send'])->middleware('permission:sales_links.create')->name('links.send');
    Route::delete('/links/{link}', [AcceptanceLinkController::class, 'destroy'])->middleware('permission:sales_links.revoke')->name('links.destroy');

    Route::prefix('/orders')->name('orders.')->middleware('permission:sales_orders.view')->group(function () {
        Route::get('/', [OrderController::class, 'index'])->name('index');
        Route::get('/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('show');
        Route::post('/{order}/deliveries', [OrderController::class, 'deliver'])->whereNumber('order')->middleware('permission:sales_orders.deliver')->name('deliver');
        Route::get('/{order}/deliveries/{delivery}/pdf', [OrderController::class, 'deliveryNote'])->whereNumber(['order', 'delivery'])->name('deliveries.pdf');
        Route::post('/{order}/deposits', [OrderController::class, 'deposit'])->whereNumber('order')->middleware('permission:sales_orders.invoice')->name('deposit');
        Route::post('/{order}/invoices', [OrderController::class, 'invoice'])->whereNumber('order')->middleware('permission:sales_orders.invoice')->name('invoice');
    });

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
