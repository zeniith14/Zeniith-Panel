<?php

use Illuminate\Support\Facades\Route;
use Modules\CrmPipeline\Http\Controllers\LeadController;
use Modules\CrmPipeline\Http\Controllers\LeadTodoController;
use Modules\CrmPipeline\Http\Controllers\LeadToolsController;
use Modules\CrmPipeline\Http\Controllers\StageController;
use Modules\CrmPipeline\Http\Middleware\EnsureLeadVisible;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::prefix('/leads')->name('leads.')->group(function () {
        Route::get('/', [LeadController::class, 'index'])->middleware('permission:leads.view')->name('index');
        Route::get('/board', [LeadController::class, 'board'])->middleware('permission:leads.view')->name('board');
        Route::post('/', [LeadController::class, 'store'])->middleware('permission:leads.create')->name('store');

        Route::get('/agenda', [LeadToolsController::class, 'agenda'])->middleware('permission:leads.view')->name('agenda');
        Route::get('/export', [LeadToolsController::class, 'export'])->middleware('permission:leads.view')->name('export');
        Route::post('/import', [LeadToolsController::class, 'import'])->middleware('permission:leads.create')->name('import');

        Route::prefix('/stages')->name('stages.')->middleware('permission:leads.configure')->group(function () {
            Route::post('/', [StageController::class, 'store'])->name('store');
            Route::put('/order', [StageController::class, 'reorder'])->name('reorder');
            Route::patch('/{stage}', [StageController::class, 'update'])->name('update');
            Route::delete('/{stage}', [StageController::class, 'destroy'])->name('destroy');
        });

        // Tutto ciò che riguarda un lead passa dal controllo di visibilità.
        Route::prefix('/{lead}')->whereNumber('lead')->group(function () {
            Route::middleware(['permission:leads.view', EnsureLeadVisible::class])->group(function () {
                Route::get('/activities', [LeadController::class, 'activities'])->name('activities.index');
                Route::get('/todos', [LeadTodoController::class, 'index'])->name('todos.index');
                Route::get('/duplicates', [LeadController::class, 'duplicates'])->name('duplicates');
            });

            Route::middleware(['permission:leads.edit', EnsureLeadVisible::class])->group(function () {
                Route::patch('/', [LeadController::class, 'update'])->name('update');
                Route::patch('/stage', [LeadController::class, 'updateStage'])->name('stage');
                Route::post('/activities', [LeadController::class, 'addActivity'])->name('activities.store');
                Route::post('/todos', [LeadTodoController::class, 'store'])->name('todos.store');
                Route::patch('/todos/{todo}', [LeadTodoController::class, 'update'])->whereNumber('todo')->name('todos.update');
                Route::patch('/todos/{todo}/complete', [LeadTodoController::class, 'complete'])->whereNumber('todo')->name('todos.complete');
                Route::delete('/todos/{todo}', [LeadTodoController::class, 'destroy'])->whereNumber('todo')->name('todos.destroy');
            });

            // Unire cancella un lead: servono entrambi i permessi.
            Route::post('/merge', [LeadController::class, 'merge'])->middleware(['permission:leads.edit', 'permission:leads.delete', EnsureLeadVisible::class])->name('merge');
            Route::post('/convert', [LeadController::class, 'convert'])->middleware(['permission:leads.convert', EnsureLeadVisible::class])->name('convert');
            Route::post('/quote', [LeadController::class, 'quote'])->middleware(['permission:leads.convert', 'permission:documents.create', EnsureLeadVisible::class])->name('quote');
            Route::delete('/', [LeadController::class, 'destroy'])->middleware(['permission:leads.delete', EnsureLeadVisible::class])->name('destroy');
        });
    });
});
