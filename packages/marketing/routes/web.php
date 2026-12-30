<?php

use Illuminate\Support\Facades\Route;
use Modules\Marketing\Http\Controllers\AutomationController;
use Modules\Marketing\Http\Controllers\MarketingCampaignController;
use Modules\Marketing\Http\Controllers\MarketingListController;
use Modules\Marketing\Http\Controllers\PublicMarketingController;
use Modules\Marketing\Models\MarketingAutomation;

// Tracciamento apertura/click (solo URL salvato nel DB) e disiscrizione GDPR via token.
Route::middleware(['web', 'throttle:120,1'])->prefix('/m')->name('marketing.public.')->group(function () {
    Route::get('/o/{token}.gif', [PublicMarketingController::class, 'trackOpen'])->name('open');
    Route::get('/c/{token}', [PublicMarketingController::class, 'trackClick'])->name('click');
    Route::get('/unsubscribe/{token}', [PublicMarketingController::class, 'showUnsubscribe'])->name('unsubscribe.show');
    Route::post('/unsubscribe/{token}', [PublicMarketingController::class, 'confirmUnsubscribe'])->name('unsubscribe.confirm');
});

Route::model('automation', MarketingAutomation::class);

Route::middleware(['web', 'auth', 'verified'])->prefix('/marketing')->name('marketing.')->group(function () {
    Route::get('/campaigns', [MarketingCampaignController::class, 'index'])->middleware('permission:marketing.view')->name('campaigns.index');
    Route::post('/campaigns', [MarketingCampaignController::class, 'store'])->middleware('permission:marketing.create')->name('campaigns.store');
    Route::get('/campaigns/{campaign}', [MarketingCampaignController::class, 'show'])->middleware('permission:marketing.view')->name('campaigns.show');
    Route::put('/campaigns/{campaign}', [MarketingCampaignController::class, 'update'])->middleware('permission:marketing.create')->name('campaigns.update');
    Route::post('/campaigns/{campaign}/test', [MarketingCampaignController::class, 'sendTest'])->middleware('permission:marketing.send')->name('campaigns.test');
    Route::post('/campaigns/{campaign}/send', [MarketingCampaignController::class, 'send'])->middleware('permission:marketing.send')->name('campaigns.send');
    Route::post('/campaigns/{campaign}/unschedule', [MarketingCampaignController::class, 'unschedule'])->middleware('permission:marketing.send')->name('campaigns.unschedule');
    Route::delete('/campaigns/{campaign}', [MarketingCampaignController::class, 'destroy'])->middleware('permission:marketing.manage')->name('campaigns.destroy');

    Route::get('/automations', [AutomationController::class, 'index'])->middleware('permission:marketing.view')->name('automations.index');
    Route::middleware('permission:marketing.send')->group(function () {
        Route::post('/automations', [AutomationController::class, 'store'])->name('automations.store');
        Route::post('/automations/{automation}/steps', [AutomationController::class, 'step'])->whereNumber('automation')->name('automations.steps.store');
        Route::post('/automations/{automation}/toggle', [AutomationController::class, 'toggle'])->whereNumber('automation')->name('automations.toggle');
    });

    Route::post('/templates', [MarketingCampaignController::class, 'storeTemplate'])->middleware('permission:marketing.create')->name('templates.store');
    Route::delete('/templates/{template}', [MarketingCampaignController::class, 'destroyTemplate'])->middleware('permission:marketing.manage')->name('templates.destroy');

    Route::get('/lists', [MarketingListController::class, 'index'])->middleware('permission:marketing.view')->name('lists.index');
    Route::post('/lists', [MarketingListController::class, 'store'])->middleware('permission:marketing.create')->name('lists.store');
    Route::get('/lists/{list}', [MarketingListController::class, 'show'])->middleware('permission:marketing.view')->name('lists.show');
    Route::post('/lists/{list}/subscribers', [MarketingListController::class, 'storeSubscriber'])->middleware('permission:marketing.create')->name('lists.subscribers.store');
    Route::post('/lists/{list}/import-customers', [MarketingListController::class, 'importCustomers'])->middleware('permission:marketing.create')->name('lists.import-customers');
    Route::patch('/lists/{list}/subscribers/{subscriber}', [MarketingListController::class, 'updateSubscriberStatus'])->middleware('permission:marketing.manage')->name('lists.subscribers.status');
    Route::post('/suppressions', [MarketingListController::class, 'storeSuppression'])->middleware('permission:marketing.manage')->name('suppressions.store');
    Route::delete('/suppressions/{suppression}', [MarketingListController::class, 'destroySuppression'])->middleware('permission:marketing.manage')->name('suppressions.destroy');
    Route::delete('/lists/{list}', [MarketingListController::class, 'destroy'])->middleware('permission:marketing.manage')->name('lists.destroy');
});
