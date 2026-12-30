<?php

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\Controllers\BillingSettingsController;
use Modules\Billing\Http\Controllers\InvoiceController;
use Modules\Billing\Http\Controllers\ScheduleController;

Route::middleware(['web', 'auth', 'verified'])->prefix('/billing')->name('billing.')->group(function () {
    Route::get('/schedule', [ScheduleController::class, 'index'])->middleware('permission:billing.view')->name('schedule.index');

    Route::get('/settings', [BillingSettingsController::class, 'edit'])->middleware('permission:billing.configure')->name('settings.edit');
    Route::put('/settings', [BillingSettingsController::class, 'update'])->middleware('permission:billing.configure')->name('settings.update');

    Route::prefix('/invoices')->name('invoices.')->group(function () {
        Route::get('/', [InvoiceController::class, 'index'])->middleware('permission:billing.view')->name('index');
        Route::post('/', [InvoiceController::class, 'store'])->middleware('permission:billing.create')->name('store');
        Route::get('/{invoice}', [InvoiceController::class, 'show'])->middleware('permission:billing.view')->name('show');
        Route::get('/{invoice}/edit', [InvoiceController::class, 'edit'])->middleware('permission:billing.create')->name('edit');
        Route::put('/{invoice}', [InvoiceController::class, 'update'])->middleware('permission:billing.create')->name('update');
        Route::post('/{invoice}/issue', [InvoiceController::class, 'issue'])->middleware('permission:billing.create')->name('issue');
        Route::get('/{invoice}/credit-note', [InvoiceController::class, 'createCreditNote'])->middleware('permission:billing.create')->name('credit-note.create');
        Route::post('/{invoice}/credit-note', [InvoiceController::class, 'storeCreditNote'])->middleware('permission:billing.create')->name('credit-note.store');
        Route::post('/{invoice}/payments', [InvoiceController::class, 'addPayment'])->middleware('permission:billing.edit')->name('payments.store');
        Route::delete('/{invoice}/payments/{payment}', [InvoiceController::class, 'destroyPayment'])->middleware('permission:billing.edit')->name('payments.destroy');
        Route::post('/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('permission:billing.edit')->name('cancel');
        Route::delete('/{invoice}', [InvoiceController::class, 'destroy'])->middleware('permission:billing.delete')->name('destroy');
        Route::get('/{invoice}/pdf', [InvoiceController::class, 'pdf'])->middleware('permission:billing.view')->name('pdf');
        Route::get('/{invoice}/xml', [InvoiceController::class, 'xml'])->middleware('permission:billing.view')->name('xml');
        Route::patch('/{invoice}/sdi-status', [InvoiceController::class, 'updateSdiStatus'])->middleware('permission:billing.edit')->name('sdi-status');
        Route::post('/{invoice}/send', [InvoiceController::class, 'sendEmail'])->middleware('permission:billing.send')->name('send');
        Route::post('/{invoice}/remind', [InvoiceController::class, 'sendReminder'])->middleware('permission:billing.send')->name('remind');
    });
});
