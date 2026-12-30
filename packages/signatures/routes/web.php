<?php

use Illuminate\Support\Facades\Route;
use Modules\Signatures\Http\Controllers\PublicSigningController;
use Modules\Signatures\Http\Controllers\SignatureRequestController;

// Pagine pubbliche di firma: protette da token SHA-256 univoco, scadenza, CSRF e throttle.
Route::middleware(['web', 'throttle:30,1'])->prefix('/sign')->name('signatures.public.')->group(function () {
    Route::get('/{token}', [PublicSigningController::class, 'show'])->name('show');
    Route::get('/{token}/download', [PublicSigningController::class, 'download'])->name('download');
    Route::post('/{token}/sign', [PublicSigningController::class, 'sign'])->name('sign');
    Route::post('/{token}/decline', [PublicSigningController::class, 'decline'])->name('decline');
});

Route::middleware(['web', 'auth', 'verified'])->prefix('/signatures')->name('signatures.')->group(function () {
    Route::get('/', [SignatureRequestController::class, 'index'])->middleware('permission:signatures.view')->name('index');
    Route::get('/create', [SignatureRequestController::class, 'create'])->middleware('permission:signatures.create')->name('create');
    Route::post('/', [SignatureRequestController::class, 'store'])->middleware('permission:signatures.create')->name('store');
    Route::get('/{signatureRequest}', [SignatureRequestController::class, 'show'])->middleware('permission:signatures.view')->name('show');
    Route::get('/{signatureRequest}/certificate', [SignatureRequestController::class, 'certificate'])->middleware('permission:signatures.view')->name('certificate');
    Route::post('/{signatureRequest}/signers/{signer}/remind', [SignatureRequestController::class, 'remind'])->middleware('permission:signatures.manage')->name('remind');
    Route::post('/{signatureRequest}/cancel', [SignatureRequestController::class, 'cancel'])->middleware('permission:signatures.manage')->name('cancel');
});
