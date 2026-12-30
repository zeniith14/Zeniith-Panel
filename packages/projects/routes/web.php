<?php

use Illuminate\Support\Facades\Route;
use Modules\Projects\Http\Controllers\MyTaskController;
use Modules\Projects\Http\Controllers\ProjectController;
use Modules\Projects\Http\Controllers\TaskController;
use Modules\Projects\Http\Controllers\TimeReportController;
use Modules\Projects\Http\Controllers\TimesheetController;
use Modules\Projects\Models\TimeEntry;

Route::model('entry', TimeEntry::class);

Route::middleware(['web', 'auth', 'verified'])->prefix('/projects')->name('projects.')->group(function () {
    Route::get('/', [ProjectController::class, 'index'])->middleware('permission:projects.view')->name('index');
    Route::post('/', [ProjectController::class, 'store'])->middleware('permission:projects.create')->name('store');
    Route::get('/mine', MyTaskController::class)->middleware('permission:projects.view')->name('mine');
    Route::get('/{project}', [ProjectController::class, 'show'])->middleware('permission:projects.view')->name('show');
    Route::put('/{project}', [ProjectController::class, 'update'])->middleware('permission:projects.edit')->name('update');
    Route::delete('/{project}', [ProjectController::class, 'destroy'])->middleware('permission:projects.delete')->name('destroy');

    Route::prefix('/{project}')->scopeBindings()->group(function () {
        Route::get('/tasks', [TaskController::class, 'index'])->middleware('permission:projects.view')->name('tasks.index');
        // Può commentare chiunque veda il progetto.
        Route::post('/tasks/{task}/comments', [TaskController::class, 'storeComment'])->middleware('permission:projects.view')->name('tasks.comments.store');
        Route::middleware('permission:projects.edit')->group(function () {
            Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
            Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
            Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
            Route::post('/milestones', [TaskController::class, 'storeMilestone'])->name('milestones.store');
            Route::delete('/milestones/{milestone}', [TaskController::class, 'destroyMilestone'])->name('milestones.destroy');
        });
    });
});

Route::middleware(['web', 'auth', 'verified', 'permission:timesheets.view'])->prefix('/timesheets')->name('timesheets.')->group(function () {
    Route::get('/', [TimesheetController::class, 'index'])->name('index');
    Route::post('/', [TimesheetController::class, 'store'])->name('store');
    Route::patch('/{entry}', [TimesheetController::class, 'update'])->whereNumber('entry')->name('update');
    Route::delete('/{entry}', [TimesheetController::class, 'destroy'])->whereNumber('entry')->name('destroy');
    Route::post('/timer', [TimesheetController::class, 'startTimer'])->name('timer.start');
    Route::post('/timer/stop', [TimesheetController::class, 'stopTimer'])->name('timer.stop');
    Route::delete('/timer', [TimesheetController::class, 'discardTimer'])->name('timer.discard');
    Route::get('/report', [TimeReportController::class, 'index'])->name('report');
    Route::post('/projects/{project}/invoice', [TimeReportController::class, 'invoice'])->whereNumber('project')->middleware('permission:timesheets.invoice')->name('invoice');
});
