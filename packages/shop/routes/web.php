<?php

use Illuminate\Support\Facades\Route;
use Modules\Shop\Http\Controllers\ShopController;
use Modules\Shop\Http\Controllers\StorefrontController;
use Modules\Shop\Models\Order;
use Modules\Shop\Models\Product;

Route::model('shopProduct', Product::class);
Route::model('shopOrder', Order::class);

Route::middleware(['web', 'throttle:90,1'])->prefix('/negozio')->name('store.')->group(function () {
    Route::get('/', [StorefrontController::class, 'index'])->name('index');
    Route::get('/carrello', [StorefrontController::class, 'cart'])->name('cart');
    Route::post('/carrello', [StorefrontController::class, 'update'])->name('update');
    Route::post('/ordine', [StorefrontController::class, 'order'])->middleware('throttle:5,1,store-order')->name('order');
});

Route::middleware(['web', 'auth', 'verified', 'permission:shop.manage'])->prefix('/shop')->name('shop.')->group(function () {
    Route::get('/', [ShopController::class, 'index'])->name('index');
    Route::post('/products', [ShopController::class, 'product'])->name('products.store');
    Route::post('/products/{shopProduct}/toggle', [ShopController::class, 'toggle'])->whereNumber('shopProduct')->name('products.toggle');
    Route::put('/orders/{shopOrder}', [ShopController::class, 'status'])->whereNumber('shopOrder')->name('orders.update');
    Route::post('/orders/{shopOrder}/invoice', [ShopController::class, 'invoice'])->whereNumber('shopOrder')->name('orders.invoice');
});
