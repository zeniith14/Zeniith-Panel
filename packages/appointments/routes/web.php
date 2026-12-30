<?php

use Illuminate\Support\Facades\Route;
use Modules\Appointments\Http\Controllers\AppointmentController;
use Modules\Appointments\Http\Controllers\BookingController;
use Modules\Appointments\Models\Appointment;
use Modules\Appointments\Models\AppointmentType;

Route::model('appointment', Appointment::class);
Route::model('appointmentType', AppointmentType::class);

// Prenotazione: senza account. Solo i tipi pubblici; per annullare serve il link firmato.
Route::middleware(['web', 'throttle:60,1'])->prefix('/prenota')->name('booking.')->group(function (): void {
    Route::middleware('signed:relative')->whereNumber('appointment')->group(function (): void {
        Route::get('/appuntamento/{appointment}', [BookingController::class, 'manage'])->name('manage');
        Route::post('/appuntamento/{appointment}', [BookingController::class, 'cancel'])->name('cancel');
        Route::post('/appuntamento/{appointment}/sposta', [BookingController::class, 'move'])->name('move');
    });
    Route::get('/{slug}', [BookingController::class, 'show'])->name('show');
    Route::post('/{slug}', [BookingController::class, 'store'])->middleware('throttle:5,1,booking')->name('store');
});

Route::middleware(['web', 'auth', 'verified', 'permission:appointments.view'])->prefix('/appointments')->name('appointments.')->group(function (): void {
    Route::get('/', [AppointmentController::class, 'index'])->name('index');

    Route::middleware('permission:appointments.edit')->group(function (): void {
        Route::post('/', [AppointmentController::class, 'store'])->name('store');
        Route::post('/{appointment}/move', [AppointmentController::class, 'move'])->whereNumber('appointment')->name('move');
        Route::post('/{appointment}/cancel', [AppointmentController::class, 'cancel'])->whereNumber('appointment')->name('cancel');
    });

    Route::middleware('permission:appointments.configure')->group(function (): void {
        Route::get('/types', [AppointmentController::class, 'types'])->name('types');
        Route::post('/types', [AppointmentController::class, 'saveType'])->name('types.store');
        Route::put('/types/{appointmentType}', [AppointmentController::class, 'saveType'])->whereNumber('appointmentType')->name('types.update');
    });
});
