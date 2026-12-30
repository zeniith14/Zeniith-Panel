<?php

use Illuminate\Support\Facades\Route;
use Modules\Fleet\Http\Controllers\FleetController;
use Modules\Fleet\Models\Deadline;
use Modules\Fleet\Models\Vehicle;

Route::model('fleetVehicle', Vehicle::class);
Route::model('fleetDeadline', Deadline::class);

Route::middleware(['web', 'auth', 'verified'])->prefix('/fleet')->name('fleet.')->group(function () {
    Route::middleware('permission:fleet.view')->group(function () {
        Route::get('/', [FleetController::class, 'index'])->name('index');
        Route::get('/vehicles/{fleetVehicle}', [FleetController::class, 'show'])->whereNumber('fleetVehicle')->name('show');
    });
    Route::middleware('permission:fleet.manage')->group(function () {
        Route::post('/vehicles', [FleetController::class, 'store'])->name('store');
        Route::put('/vehicles/{fleetVehicle}', [FleetController::class, 'update'])->whereNumber('fleetVehicle')->name('update');
        Route::post('/vehicles/{fleetVehicle}/deadlines', [FleetController::class, 'deadline'])->whereNumber('fleetVehicle')->name('deadlines.store');
        Route::post('/vehicles/{fleetVehicle}/services', [FleetController::class, 'service'])->whereNumber('fleetVehicle')->name('services.store');
        Route::post('/deadlines/{fleetDeadline}/done', [FleetController::class, 'done'])->whereNumber('fleetDeadline')->name('deadlines.done');
    });
});
