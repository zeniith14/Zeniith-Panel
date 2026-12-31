<?php

use Illuminate\Support\Facades\Route;
use Modules\Ai\Http\Controllers\SettingsController;

Route::middleware(['web', 'auth', 'verified', 'permission:ai.configure'])->prefix('/settings/ai')->name('settings.ai.')->group(function (): void {
    Route::get('/', [SettingsController::class, 'index'])->name('index');
    Route::put('/', [SettingsController::class, 'update'])->name('update');
    Route::middleware('throttle:10,1')->group(function (): void {
        Route::post('/models', [SettingsController::class, 'models'])->name('models');
        Route::post('/test', [SettingsController::class, 'test'])->name('test');
    });
});
