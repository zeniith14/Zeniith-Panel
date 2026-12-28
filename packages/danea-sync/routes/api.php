<?php

use Illuminate\Support\Facades\Route;
use Modules\DaneaSync\Http\Controllers\Api\DaneaSyncController;

// Endpoint consumato dallo script Python esterno di importazione Danea.
// Protetto dal middleware 'danea.token' (bearer token statico via env()),
// registrato da DaneaSyncServiceProvider.
Route::post('/danea/sync', [DaneaSyncController::class, 'sync'])
    ->middleware('danea.token')
    ->name('api.danea.sync');

Route::get('/danea/sync-command', [DaneaSyncController::class, 'pendingCommand'])
    ->middleware('danea.token')
    ->name('api.danea.sync-command');
