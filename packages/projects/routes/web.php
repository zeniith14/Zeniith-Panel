<?php

use Illuminate\Support\Facades\Route;
use Modules\Projects\Http\Controllers\ProjectController;
use Modules\Projects\Http\Controllers\TaskController;

Route::middleware(['web', 'auth', 'verified'])->prefix('/projects')->name('projects.')->group(function () {
    Route::get('/', [ProjectController::class, 'index'])->middleware('permission:projects.view')->name('index');
    Route::post('/', [ProjectController::class, 'store'])->middleware('permission:projects.create')->name('store');
    Route::get('/{project}', [ProjectController::class, 'show'])->middleware('permission:projects.view')->name('show');
    Route::put('/{project}', [ProjectController::class, 'update'])->middleware('permission:projects.edit')->name('update');
    Route::delete('/{project}', [ProjectController::class, 'destroy'])->middleware('permission:projects.delete')->name('destroy');

    Route::prefix('/{project}')->scopeBindings()->group(function () {
        Route::get('/tasks', [TaskController::class, 'index'])->middleware('permission:projects.view')->name('tasks.index');
        Route::middleware('permission:projects.edit')->group(function () {
            Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
            Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
            Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
            Route::post('/milestones', [TaskController::class, 'storeMilestone'])->name('milestones.store');
            Route::delete('/milestones/{milestone}', [TaskController::class, 'destroyMilestone'])->name('milestones.destroy');
        });
    });
});
