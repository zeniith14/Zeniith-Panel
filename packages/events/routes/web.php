<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\Controllers\EventController;
use Modules\Events\Http\Controllers\PublicEventController;
use Modules\Events\Models\Event;

Route::model('event', Event::class);

Route::middleware(['web', 'throttle:60,1'])->prefix('/eventi')->name('event-page.')->group(function () {
    Route::get('/{slug}', [PublicEventController::class, 'show'])->name('show');
    Route::post('/{slug}', [PublicEventController::class, 'register'])->middleware('throttle:5,1,event-page')->name('register');
});

Route::middleware(['web', 'auth', 'verified', 'permission:events.view'])->prefix('/events')->name('events.')->group(function () {
    Route::get('/', [EventController::class, 'index'])->name('index');
    Route::get('/{event}', [EventController::class, 'show'])->whereNumber('event')->name('show');

    Route::middleware('permission:events.manage')->group(function () {
        Route::post('/', [EventController::class, 'store'])->name('store');
        Route::put('/{event}', [EventController::class, 'update'])->whereNumber('event')->name('update');
        Route::put('/{event}/registrations/{registration}', [EventController::class, 'registration'])->whereNumber(['event', 'registration'])->name('registrations.update');
    });
});
