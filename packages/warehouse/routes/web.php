<?php

use Illuminate\Support\Facades\Route;
use Modules\Warehouse\Http\Controllers\InventoryController;
use Modules\Warehouse\Http\Controllers\WarehouseController;

Route::middleware(['web', 'auth', 'verified'])->prefix('/warehouse')->name('warehouse.')->group(function () {
    Route::get('/', [WarehouseController::class, 'index'])->middleware('permission:warehouse.view')->name('index');
    Route::get('/export', [InventoryController::class, 'export'])->middleware('permission:warehouse.view')->name('export');
    Route::get('/inventory', [InventoryController::class, 'index'])->middleware('permission:warehouse.move')->name('inventory');
    Route::post('/inventory', [InventoryController::class, 'store'])->middleware('permission:warehouse.move')->name('inventory.store');
    Route::get('/items/{item}', [WarehouseController::class, 'item'])->middleware('permission:warehouse.view')->name('items.show');
    Route::post('/movements', [WarehouseController::class, 'move'])->middleware('permission:warehouse.move')->name('movements.store');
    Route::post('/items/{item}/minimum', [WarehouseController::class, 'minimum'])->middleware('permission:warehouse.edit')->name('items.minimum');
    Route::post('/warehouses', [WarehouseController::class, 'storeWarehouse'])->middleware('permission:warehouse.edit')->name('warehouses.store');
    Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'updateWarehouse'])->middleware('permission:warehouse.edit')->name('warehouses.update');
});
