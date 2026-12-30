<?php

use Illuminate\Support\Facades\Route;
use Modules\Todo\Http\Controllers\TodoController;

Route::middleware(['web', 'auth', 'verified', 'permission:todo.use'])->prefix('/todo')->name('todo.')->group(function () {
    Route::get('/', [TodoController::class, 'index'])->name('index');
    Route::post('/', [TodoController::class, 'store'])->name('store');
    Route::post('/{task}/toggle', [TodoController::class, 'toggle'])->whereNumber('task')->name('toggle');
    Route::delete('/{task}', [TodoController::class, 'destroy'])->whereNumber('task')->name('destroy');
});
