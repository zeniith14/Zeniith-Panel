<?php

use App\Http\Controllers\Api\TechnicianAuthenticationController;
use App\Http\Controllers\Api\TechnicianShiftController;
use App\Http\Controllers\Api\TechnicianWorkOrderAttachmentController;
use App\Http\Controllers\Api\TechnicianWorkOrderController;
use App\Http\Controllers\Api\VoiceAssistantController;
use Illuminate\Support\Facades\Route;

// Assistente vocale AI (Voice API di GUI-CHIAMATE): cerca il cliente dal
// nome pronunciato e apre il ticket di assistenza a fine chiamata.
// Protetti dal middleware 'voice.token' (bearer token statico via env()).
Route::middleware('voice.token')->prefix('voice')->group(function (): void {
    Route::post('/find-customer', [VoiceAssistantController::class, 'findCustomer'])
        ->name('api.voice.find-customer');
    Route::post('/find-customer-by-phone', [VoiceAssistantController::class, 'findCustomerByPhone'])
        ->name('api.voice.find-customer-by-phone');
    Route::post('/connection-status', [VoiceAssistantController::class, 'connectionStatus'])
        ->name('api.voice.connection-status');
    Route::post('/tickets', [VoiceAssistantController::class, 'storeTicket'])
        ->name('api.voice.tickets');

    // Segretario vocale (ufficio): titolo e operatore a voce, ticket dettato
    // da un collega, non da un cliente. Stesso token 'voice.token'.
    Route::post('/find-operator', [VoiceAssistantController::class, 'findOperator'])
        ->name('api.voice.find-operator');
    Route::post('/secretary-tickets', [VoiceAssistantController::class, 'storeSecretaryTicket'])
        ->name('api.voice.secretary-tickets');
});

// API limitata all'app: il tecnico riceve esclusivamente gli ordini assegnati.
Route::post('/technician/auth/login', [TechnicianAuthenticationController::class, 'login'])->middleware('throttle:6,1');

Route::middleware('mobile.token')->prefix('technician')->group(function (): void {
    Route::get('/shift/current', [TechnicianShiftController::class, 'current']);
    Route::post('/shift/start', [TechnicianShiftController::class, 'start']);
    Route::get('/work-orders', [TechnicianWorkOrderController::class, 'index']);
    Route::get('/work-orders/{workOrder}', [TechnicianWorkOrderController::class, 'show']);
    Route::post('/work-orders/{workOrder}/events', [TechnicianWorkOrderController::class, 'storeEvent']);
    Route::post('/work-orders/{workOrder}/attachments', [TechnicianWorkOrderAttachmentController::class, 'store'])
        ->name('api.technician.attachments.store');
    Route::put('/work-orders/{workOrder}/materials', [TechnicianWorkOrderController::class, 'updateMaterials']);
});
