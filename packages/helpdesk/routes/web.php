<?php

use Illuminate\Support\Facades\Route;
use Modules\Helpdesk\Http\Controllers\PortalController;
use Modules\Helpdesk\Http\Controllers\SettingsController;
use Modules\Helpdesk\Http\Controllers\TicketAiController;
use Modules\Helpdesk\Http\Controllers\TicketController;
use Modules\Helpdesk\Http\Controllers\TicketTimelineController;

// Portale del cliente: senza accesso al pannello, con link firmati.
Route::middleware(['web', 'throttle:30,1'])->prefix('/assistenza')->name('portal.')->group(function (): void {
    Route::get('/', [PortalController::class, 'access'])->name('access');
    Route::post('/', [PortalController::class, 'sendLink'])->middleware('throttle:5,1,portal-link')->name('link');

    Route::middleware('signed:relative')->whereNumber(['ticket', 'attachment'])->group(function (): void {
        Route::get('/elenco', [PortalController::class, 'index'])->name('list');
        Route::post('/nuova', [PortalController::class, 'store'])->name('store');
        Route::get('/richiesta/{ticket}', [PortalController::class, 'show'])->name('ticket');
        Route::post('/richiesta/{ticket}', [PortalController::class, 'reply'])->name('reply');
        Route::post('/richiesta/{ticket}/voto', [PortalController::class, 'rate'])->name('rate');
        Route::get('/richiesta/{ticket}/allegato/{attachment}', [PortalController::class, 'attachment'])->name('attachment');
    });
});

Route::middleware(['web', 'auth', 'verified'])->group(function (): void {
    Route::prefix('/tickets')->name('tickets.')->group(function (): void {
        Route::middleware('permission:tickets.view')->group(function (): void {
            Route::get('/', [TicketController::class, 'index'])->name('index');
            Route::get('/board', [TicketController::class, 'board'])->name('board');
            Route::get('/list', [TicketController::class, 'list'])->name('list');
            Route::get('/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('show');
            Route::get('/{ticket}/detail', [TicketController::class, 'detail'])->whereNumber('ticket')->name('detail');
            Route::get('/{ticket}/attachments/{attachment}', [TicketTimelineController::class, 'downloadAttachment'])->whereNumber(['ticket', 'attachment'])->name('attachments.download');
        });

        Route::get('/customers', [TicketController::class, 'customers'])->middleware('permission:tickets.create|tickets.update')->name('customers');
        Route::post('/', [TicketController::class, 'store'])->middleware('permission:tickets.create')->name('store');
        Route::post('/{ticket}/messages', [TicketTimelineController::class, 'storeMessage'])->whereNumber('ticket')->middleware('permission:tickets.reply')->name('messages.store');

        // Rispondono solo se il plugin IA è acceso e configurato.
        Route::middleware(['permission:tickets.reply', 'permission:ai.use'])->whereNumber('ticket')->group(function (): void {
            Route::post('/{ticket}/ai/{task}', [TicketAiController::class, 'store'])->whereIn('task', ['summary', 'reply'])->middleware('throttle:20,1')->name('ai.store');
            Route::get('/{ticket}/ai-answers/{answer}', [TicketAiController::class, 'show'])->whereUuid('answer')->name('ai.show');
        });

        Route::middleware('permission:tickets.update')->whereNumber(['ticket', 'activity', 'workOrder'])->group(function (): void {
            Route::patch('/{ticket}', [TicketController::class, 'update'])->name('update');
            Route::post('/{ticket}/activities', [TicketTimelineController::class, 'storeActivity'])->name('activities.store');
            Route::patch('/{ticket}/activities/{activity}/complete', [TicketTimelineController::class, 'completeActivity'])->name('activities.complete');
            Route::delete('/{ticket}/activities/{activity}', [TicketTimelineController::class, 'destroyActivity'])->name('activities.destroy');
            Route::post('/{ticket}/work-orders', [TicketTimelineController::class, 'storeWorkOrder'])->name('work-orders.store');
            Route::post('/{ticket}/work-orders/link', [TicketTimelineController::class, 'linkWorkOrder'])->name('work-orders.link');
            Route::delete('/{ticket}/work-orders/{workOrder}', [TicketTimelineController::class, 'unlinkWorkOrder'])->name('work-orders.unlink');
        });
    });

    Route::prefix('/settings/helpdesk')->name('settings.helpdesk.')->middleware('permission:tickets.configure')->group(function (): void {
        Route::get('/', [SettingsController::class, 'index'])->name('index');
        Route::post('/teams', [SettingsController::class, 'storeTeam'])->name('teams.store');
        Route::put('/teams/{team}', [SettingsController::class, 'updateTeam'])->name('teams.update');
        Route::delete('/teams/{team}', [SettingsController::class, 'destroyTeam'])->name('teams.destroy');
        Route::put('/teams/{team}/mailbox', [SettingsController::class, 'updateMailbox'])->name('mailbox.update');
        Route::delete('/teams/{team}/mailbox', [SettingsController::class, 'destroyMailbox'])->name('mailbox.destroy');
        Route::post('/stages', [SettingsController::class, 'storeStage'])->name('stages.store');
        Route::put('/stages/{stage}', [SettingsController::class, 'updateStage'])->name('stages.update');
        Route::patch('/stages/{stage}/move', [SettingsController::class, 'moveStage'])->name('stages.move');
        Route::delete('/stages/{stage}', [SettingsController::class, 'destroyStage'])->name('stages.destroy');
        Route::post('/types', [SettingsController::class, 'storeType'])->name('types.store');
        Route::put('/types/{type}', [SettingsController::class, 'updateType'])->name('types.update');
        Route::delete('/types/{type}', [SettingsController::class, 'destroyType'])->name('types.destroy');
        Route::put('/sla', [SettingsController::class, 'updateSla'])->name('sla.update');
    });
});
