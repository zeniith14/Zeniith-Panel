<?php

use Illuminate\Support\Facades\Route;
use Modules\Maintenance\Http\Controllers\MaintenanceController;
use Modules\Maintenance\Models\Equipment;
use Modules\Maintenance\Models\MaintenanceRequest;

Route::model('maintenanceRequest', MaintenanceRequest::class);
Route::model('equipment', Equipment::class);

Route::middleware(['web', 'auth', 'verified'])->prefix('/maintenance')->name('maintenance.')->group(function () {
    Route::middleware('permission:maintenance.use|maintenance.manage')->group(function () {
        Route::get('/', [MaintenanceController::class, 'index'])->name('index');
        Route::post('/requests', [MaintenanceController::class, 'store'])->name('store');
    });
    Route::middleware('permission:maintenance.manage')->group(function () {
        Route::put('/requests/{maintenanceRequest}', [MaintenanceController::class, 'update'])->whereNumber('maintenanceRequest')->name('update');
        Route::post('/equipment', [MaintenanceController::class, 'equipment'])->name('equipment.store');
        Route::put('/equipment/{equipment}', [MaintenanceController::class, 'equipment'])->whereNumber('equipment')->name('equipment.update');
    });
});
