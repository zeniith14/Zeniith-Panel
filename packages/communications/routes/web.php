<?php

use Illuminate\Support\Facades\Route;
use Modules\Communications\Http\Controllers\ConversationController;
use Modules\Communications\Http\Controllers\PhoneController;
use Modules\Communications\Http\Controllers\SettingsController;
use Modules\Communications\Http\Controllers\TeamChannelController;
use Modules\Communications\Http\Controllers\WebhookController;

// Senza il gruppo "web": chi chiama è un programma, si riconosce dalla firma.
Route::post('/hooks/communications/{slug}', WebhookController::class)->middleware('throttle:120,1')->name('communications.webhook');

Route::middleware(['web', 'auth', 'verified'])->prefix('/communications')->name('communications.')->group(function () {
    Route::get('/', [ConversationController::class, 'index'])->middleware('permission:communications.view')->name('index');
    Route::get('/conversations', [ConversationController::class, 'list'])->middleware('permission:communications.view')->name('list');
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show'])->middleware('permission:communications.view')->name('show');

    Route::get('/phone', [PhoneController::class, 'index'])->middleware('permission:communications.view')->name('phone.index');
    Route::get('/phone/directory', [PhoneController::class, 'directory'])->middleware('permission:communications.view')->name('phone.directory');

    Route::get('/channels', [TeamChannelController::class, 'index'])->middleware('permission:communications.view')->name('channels.index');

    Route::middleware('permission:communications.reply')->group(function () {
        Route::post('/conversations', [ConversationController::class, 'store'])->name('store');
        Route::patch('/conversations/{conversation}', [ConversationController::class, 'update'])->name('update');
        Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'message'])->name('messages.store');
        Route::post('/conversations/{conversation}/ticket', [ConversationController::class, 'ticket'])->name('ticket');

        Route::post('/phone/calls', [PhoneController::class, 'store'])->name('phone.calls.store');
        Route::patch('/phone/calls/{call}', [PhoneController::class, 'update'])->name('phone.calls.update');
        Route::post('/phone/calls/{call}/ticket', [PhoneController::class, 'openTicket'])->name('phone.calls.ticket');

        Route::post('/channels', [TeamChannelController::class, 'store'])->name('channels.store');
        Route::post('/channels/{channel}/messages', [TeamChannelController::class, 'storeMessage'])->name('channels.messages.store');
        Route::delete('/channels/{channel}', [TeamChannelController::class, 'destroy'])->name('channels.destroy');
    });

    Route::middleware('permission:communications.configure')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::post('/mailboxes', [SettingsController::class, 'storeMailbox'])->name('mailboxes.store');
        Route::delete('/mailboxes/{mailbox}', [SettingsController::class, 'destroyMailbox'])->name('mailboxes.destroy');
        Route::post('/webhooks', [SettingsController::class, 'storeWebhook'])->name('webhooks.store');
        Route::delete('/webhooks/{webhook}', [SettingsController::class, 'destroyWebhook'])->name('webhooks.destroy');
        Route::post('/canned-responses', [SettingsController::class, 'storeCannedResponse'])->name('canned-responses.store');
        Route::delete('/canned-responses/{cannedResponse}', [SettingsController::class, 'destroyCannedResponse'])->name('canned-responses.destroy');
    });
});
