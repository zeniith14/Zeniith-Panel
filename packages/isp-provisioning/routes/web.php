<?php

use Illuminate\Support\Facades\Route;
use Modules\IspProvisioning\Http\Controllers\CustomerSiteServiceController;
use Modules\IspProvisioning\Http\Controllers\ServiceControlController;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::prefix('/clients/{customer}/sites/{site}/services')->name('customer-services.')->scopeBindings()->group(function () {
        Route::get('/', [CustomerSiteServiceController::class, 'index'])->middleware('permission:services.view')->name('index');
        Route::post('/', [CustomerSiteServiceController::class, 'store'])->middleware('permission:services.manage')->name('store');
        Route::patch('/{assignment}', [CustomerSiteServiceController::class, 'update'])->middleware('permission:services.manage')->name('update');
        Route::post('/{assignment}/transition', [CustomerSiteServiceController::class, 'transition'])->middleware('permission:services.manage')->name('transition');
        Route::get('/{assignment}/credentials', [CustomerSiteServiceController::class, 'credentials'])->middleware('permission:services.credentials_view')->name('credentials');
        Route::post('/{assignment}/credentials/rotate', [CustomerSiteServiceController::class, 'rotateCredentials'])->middleware('permission:services.credentials_manage')->name('credentials.rotate');
        Route::post('/plans', [CustomerSiteServiceController::class, 'storePlan'])->middleware('permission:services.manage')->name('plans.store');
    });

    Route::prefix('/clients/{customer}/control')->name('clients.control.')->middleware('permission:services.control')->group(function () {
        Route::get('/', [ServiceControlController::class, 'index'])->name('index');
        Route::get('/services', [ServiceControlController::class, 'services'])->name('services');
        Route::get('/services/{assignment}/pppoe-status', [ServiceControlController::class, 'pppoeStatus'])->name('pppoe-status');
        Route::get('/services/{assignment}/sessions', [ServiceControlController::class, 'sessions'])->name('sessions');
        Route::get('/services/{assignment}/sessions/export', [ServiceControlController::class, 'exportSessions'])->name('sessions.export');
        Route::post('/services/{assignment}/ping', [ServiceControlController::class, 'ping'])->name('ping');
        Route::get('/services/{assignment}/traffic', [ServiceControlController::class, 'traffic'])->name('traffic');
        Route::post('/services/{assignment}/check', [ServiceControlController::class, 'check'])->name('check');
        Route::get('/services/{assignment}/zabbix', [ServiceControlController::class, 'zabbix'])->name('zabbix');
    });
});
