<?php

use Illuminate\Support\Facades\Route;
use Modules\CrmPipeline\Http\Controllers\LeadController;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::prefix('/leads')->name('leads.')->group(function () {
        Route::get('/', [LeadController::class, 'index'])->middleware('permission:leads.view')->name('index');
        Route::get('/board', [LeadController::class, 'board'])->middleware('permission:leads.view')->name('board');
        Route::get('/{lead}/activities', [LeadController::class, 'activities'])->middleware('permission:leads.view')->name('activities.index');
        Route::post('/', [LeadController::class, 'store'])->middleware('permission:leads.create')->name('store');
        Route::patch('/{lead}', [LeadController::class, 'update'])->middleware('permission:leads.edit')->name('update');
        Route::patch('/{lead}/stage', [LeadController::class, 'updateStage'])->middleware('permission:leads.edit')->name('stage');
        Route::post('/{lead}/activities', [LeadController::class, 'addActivity'])->middleware('permission:leads.edit')->name('activities.store');
        Route::post('/{lead}/convert', [LeadController::class, 'convert'])->middleware('permission:leads.convert')->name('convert');
        Route::delete('/{lead}', [LeadController::class, 'destroy'])->middleware('permission:leads.delete')->name('destroy');
    });
});
