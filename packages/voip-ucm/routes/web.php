<?php

use Illuminate\Support\Facades\Route;
use Modules\VoipUcm\Http\Controllers\CustomerSiteUcmController;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::patch('/clients/{customer}/sites/{site}/ucm', [CustomerSiteUcmController::class, 'update'])
        ->middleware('permission:clients.edit')
        ->name('clients.sites.ucm.update');

    Route::get('/clients/{customer}/sites/{site}/ucm-extensions', [CustomerSiteUcmController::class, 'extensions'])
        ->middleware('permission:clients.edit')
        ->name('clients.sites.ucm-extensions');

    Route::post('/clients/{customer}/sites/{site}/ucm-extensions', [CustomerSiteUcmController::class, 'updateExtensions'])
        ->middleware('permission:clients.edit')
        ->name('clients.sites.ucm-extensions.update');
});
