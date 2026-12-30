<?php

use Illuminate\Support\Facades\Route;
use Modules\Calendar\Http\Controllers\CalendarController;
use Modules\Calendar\Models\Event;

Route::model('calendarEvent', Event::class);

Route::middleware(['web', 'auth', 'verified', 'permission:calendar.use'])->prefix('/calendar')->name('calendar.')->group(function () {
    Route::get('/', [CalendarController::class, 'index'])->name('index');
    Route::post('/', [CalendarController::class, 'store'])->name('store');
    Route::put('/{calendarEvent}', [CalendarController::class, 'update'])->whereNumber('calendarEvent')->name('update');
    Route::delete('/{calendarEvent}', [CalendarController::class, 'destroy'])->whereNumber('calendarEvent')->name('destroy');
});
