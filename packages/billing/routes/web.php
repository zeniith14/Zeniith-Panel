<?php

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\Controllers\InvoiceController;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::prefix('/billing/invoices')->name('billing.invoices.')->group(function () {
        Route::get('/', [InvoiceController::class, 'index'])->middleware('permission:billing.view')->name('index');
        Route::post('/', [InvoiceController::class, 'store'])->middleware('permission:billing.create')->name('store');
        Route::post('/{invoice}/issue', [InvoiceController::class, 'issue'])->middleware('permission:billing.create')->name('issue');
        Route::post('/{invoice}/payments', [InvoiceController::class, 'addPayment'])->middleware('permission:billing.edit')->name('payments.store');
        Route::post('/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('permission:billing.edit')->name('cancel');
        Route::delete('/{invoice}', [InvoiceController::class, 'destroy'])->middleware('permission:billing.delete')->name('destroy');
    });
});
