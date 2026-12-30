<?php

use Illuminate\Support\Facades\Route;
use Modules\Approvals\Http\Controllers\ApprovalController;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Approvals\Models\Category;

Route::model('approvalRequest', ApprovalRequest::class);
Route::model('approvalCategory', Category::class);

Route::middleware(['web', 'auth', 'verified', 'permission:approvals.use'])->prefix('/approvals')->name('approvals.')->group(function () {
    Route::get('/', [ApprovalController::class, 'index'])->name('index');
    Route::post('/', [ApprovalController::class, 'store'])->name('store');
    Route::post('/{approvalRequest}/decide', [ApprovalController::class, 'decide'])->whereNumber('approvalRequest')->name('decide');
    Route::post('/{approvalRequest}/withdraw', [ApprovalController::class, 'withdraw'])->whereNumber('approvalRequest')->name('withdraw');

    Route::middleware('permission:approvals.manage')->group(function () {
        Route::post('/categories', [ApprovalController::class, 'category'])->name('categories.store');
        Route::put('/categories/{approvalCategory}', [ApprovalController::class, 'category'])->whereNumber('approvalCategory')->name('categories.update');
    });
});
