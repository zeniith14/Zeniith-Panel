<?php

use Illuminate\Support\Facades\Route;
use Modules\Livechat\Http\Controllers\AgentController;
use Modules\Livechat\Http\Controllers\VisitorController;
use Modules\Livechat\Models\Chat;

Route::model('liveChat', Chat::class);

Route::middleware(['web', 'throttle:120,1'])->prefix('/chat')->name('chat.')->group(function () {
    Route::get('/', [VisitorController::class, 'start'])->name('start');
    Route::post('/', [VisitorController::class, 'open'])->middleware('throttle:5,1,chat-open')->name('open');
    Route::get('/{token}', [VisitorController::class, 'show'])->name('show');
    Route::get('/{token}/messages', [VisitorController::class, 'messages'])->name('messages');
    Route::post('/{token}/messages', [VisitorController::class, 'send'])->middleware('throttle:30,1,chat-send')->name('send');
});

Route::middleware(['web', 'auth', 'verified', 'permission:livechat.answer'])->prefix('/livechat')->name('livechat.')->group(function () {
    Route::get('/', [AgentController::class, 'index'])->name('index');
    Route::post('/{liveChat}', [AgentController::class, 'reply'])->whereNumber('liveChat')->name('reply');
    Route::post('/{liveChat}/close', [AgentController::class, 'close'])->whereNumber('liveChat')->name('close');
});
