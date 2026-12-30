<?php

use Illuminate\Support\Facades\Route;
use Modules\Purchasing\Http\Controllers\PurchaseController;
use Modules\Purchasing\Http\Controllers\PurchaseRequestController;
use Modules\Purchasing\Http\Controllers\ReorderController;
use Modules\Purchasing\Http\Controllers\SupplierController;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\Supplier;

// Nomi brevi nelle rotte, senza urtare quelli di altri plugin.
Route::model('purchaseOrder', PurchaseOrder::class);
Route::model('supplier', Supplier::class);

// Chiedere un acquisto può chiunque abbia "purchases.request", anche senza vedere gli ordini.
Route::middleware(['web', 'auth', 'verified', 'permission:purchases.request|purchases.edit'])->prefix('/purchasing/requests')->name('purchasing.requests.')->group(function () {
    Route::get('/', [PurchaseRequestController::class, 'index'])->name('index');
    Route::post('/', [PurchaseRequestController::class, 'store'])->name('store');
    Route::post('/decide', [PurchaseRequestController::class, 'decide'])->middleware('permission:purchases.edit')->name('decide');
});

Route::middleware(['web', 'auth', 'verified', 'permission:purchases.edit'])->prefix('/purchasing/reorder')->name('purchasing.reorder.')->group(function () {
    Route::get('/', [ReorderController::class, 'index'])->name('index');
    Route::post('/', [ReorderController::class, 'store'])->name('store');
});

Route::middleware(['web', 'auth', 'verified', 'permission:purchases.view'])->prefix('/purchasing')->name('purchasing.')->group(function () {
    Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
    Route::get('/orders', [PurchaseController::class, 'index'])->name('orders.index');

    Route::middleware('permission:purchases.edit')->group(function () {
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
        Route::get('/orders/create', [PurchaseController::class, 'create'])->name('orders.create');
        Route::post('/orders', [PurchaseController::class, 'store'])->name('orders.store');
        Route::put('/orders/{purchaseOrder}', [PurchaseController::class, 'update'])->name('orders.update');
        Route::post('/orders/{purchaseOrder}/status', [PurchaseController::class, 'status'])->name('orders.status');
    });

    Route::get('/orders/{purchaseOrder}', [PurchaseController::class, 'show'])->whereNumber('purchaseOrder')->name('orders.show');
    Route::get('/orders/{purchaseOrder}/pdf', [PurchaseController::class, 'pdf'])->whereNumber('purchaseOrder')->name('orders.pdf');
    Route::post('/orders/{purchaseOrder}/send', [PurchaseController::class, 'send'])->middleware('permission:purchases.edit')->name('orders.send');
    Route::post('/orders/{purchaseOrder}/returns', [PurchaseController::class, 'returnGoods'])->middleware('permission:purchases.receive')->name('orders.return');
    Route::post('/orders/{purchaseOrder}/receipts', [PurchaseController::class, 'receive'])->middleware('permission:purchases.receive')->name('orders.receive');
});
