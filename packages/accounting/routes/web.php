<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounting\Http\Controllers\BillController;
use Modules\Accounting\Http\Controllers\EntryController;
use Modules\Accounting\Http\Controllers\ReportController;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Bill;
use Modules\Accounting\Models\Entry;

Route::model('ledgerAccount', Account::class);
Route::model('ledgerBill', Bill::class);
Route::model('ledgerEntry', Entry::class);

Route::middleware(['web', 'auth', 'verified', 'permission:accounting.view'])->prefix('/accounting')->name('accounting.')->group(function () {
    Route::get('/', [EntryController::class, 'index'])->name('index');
    Route::get('/bills', [BillController::class, 'index'])->name('bills');
    Route::get('/reports', [ReportController::class, 'reports'])->name('reports');
    Route::get('/export', [ReportController::class, 'export'])->name('export');
    Route::get('/accounts', [ReportController::class, 'accounts'])->name('accounts');
    Route::get('/accounts/{ledgerAccount}', [ReportController::class, 'ledger'])->whereNumber('ledgerAccount')->name('ledger');

    Route::middleware('permission:accounting.post')->group(function () {
        Route::post('/entries', [EntryController::class, 'store'])->name('store');
        Route::post('/entries/{ledgerEntry}/reverse', [EntryController::class, 'reverse'])->whereNumber('ledgerEntry')->name('reverse');
        Route::post('/import', [EntryController::class, 'import'])->name('import');
        Route::post('/bills', [BillController::class, 'store'])->name('bills.store');
        Route::post('/bills/{ledgerBill}/pay', [BillController::class, 'pay'])->whereNumber('ledgerBill')->name('bills.pay');
    });

    Route::middleware('permission:accounting.configure')->group(function () {
        Route::post('/accounts', [ReportController::class, 'saveAccount'])->name('accounts.store');
        Route::put('/accounts/{ledgerAccount}', [ReportController::class, 'saveAccount'])->whereNumber('ledgerAccount')->name('accounts.update');
        Route::post('/lock', [ReportController::class, 'lock'])->name('lock');
    });
});
