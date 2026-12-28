<?php

use Illuminate\Support\Facades\Route;
use Modules\DaneaSync\Http\Controllers\Admin\DaneaDatabaseController;
use Modules\DaneaSync\Http\Controllers\DaneaController;

// Stessa struttura di gruppi del core (routes/web.php): auth+verified fuori,
// 'root' per la sezione di sistema/admin.
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::middleware('root')->group(function (): void {
        Route::get('/system/danea-database', [DaneaDatabaseController::class, 'index'])
            ->name('system.danea-database.index');

        Route::post('/system/danea-database/sync', [DaneaDatabaseController::class, 'requestSync'])
            ->name('system.danea-database.sync');
    });

    Route::get('/danea', [DaneaController::class, 'index'])
        ->middleware('permission:danea.view')
        ->name('danea.index');
});
