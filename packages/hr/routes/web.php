<?php

use Illuminate\Support\Facades\Route;
use Modules\Hr\Http\Controllers\EmployeeController;
use Modules\Hr\Http\Controllers\ExpenseController;
use Modules\Hr\Http\Controllers\LeaveController;

Route::middleware(['web', 'auth', 'verified'])->prefix('/hr')->name('hr.')->group(function () {
    // Dipendenti e Reparti
    Route::get('/employees', [EmployeeController::class, 'index'])->middleware('permission:hr.view')->name('employees.index');
    Route::post('/employees', [EmployeeController::class, 'store'])->middleware('permission:hr.manage')->name('employees.store');
    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->middleware('permission:hr.view')->name('employees.show');
    Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->middleware('permission:hr.manage')->name('employees.update');
    Route::post('/employees/{employee}/allocations', [EmployeeController::class, 'storeAllocation'])->middleware('permission:hr.manage')->name('employees.allocations.store');
    Route::post('/departments', [EmployeeController::class, 'storeDepartment'])->middleware('permission:hr.manage')->name('departments.store');
    Route::delete('/departments/{department}', [EmployeeController::class, 'destroyDepartment'])->middleware('permission:hr.manage')->name('departments.destroy');

    // Ferie e Permessi (self-service + approvazioni + calendario team)
    Route::get('/leaves', [LeaveController::class, 'index'])->middleware('permission:hr.self')->name('leaves.index');
    Route::get('/leaves/calendar', [LeaveController::class, 'calendar'])->middleware('permission:hr.view')->name('leaves.calendar');
    Route::post('/leaves', [LeaveController::class, 'store'])->middleware('permission:hr.self')->name('leaves.store');
    Route::post('/leaves/{leave}/decide', [LeaveController::class, 'decide'])->middleware('permission:hr.approve_leaves')->name('leaves.decide');
    Route::post('/leaves/{leave}/cancel', [LeaveController::class, 'cancel'])->middleware('permission:hr.self')->name('leaves.cancel');

    // Note Spese (self-service + ricevute + approvazioni + rimborsi)
    Route::get('/expenses', [ExpenseController::class, 'index'])->middleware('permission:hr.self')->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('permission:hr.self')->name('expenses.store');
    Route::get('/expenses/{report}', [ExpenseController::class, 'show'])->middleware('permission:hr.self')->name('expenses.show');
    Route::post('/expenses/{report}/items', [ExpenseController::class, 'storeItem'])->middleware('permission:hr.self')->name('expenses.items.store');
    Route::delete('/expenses/{report}/items/{item}', [ExpenseController::class, 'destroyItem'])->middleware('permission:hr.self')->name('expenses.items.destroy');
    Route::get('/expenses/{report}/items/{item}/receipt', [ExpenseController::class, 'downloadReceipt'])->middleware('permission:hr.self')->name('expenses.items.receipt');
    Route::post('/expenses/{report}/submit', [ExpenseController::class, 'submit'])->middleware('permission:hr.self')->name('expenses.submit');
    Route::post('/expenses/{report}/decide', [ExpenseController::class, 'decide'])->middleware('permission:hr.approve_expenses')->name('expenses.decide');
    Route::post('/expenses/{report}/reimburse', [ExpenseController::class, 'reimburse'])->middleware('permission:hr.approve_expenses')->name('expenses.reimburse');
});
