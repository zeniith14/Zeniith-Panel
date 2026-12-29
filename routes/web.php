<?php

use App\Http\Controllers\Admin\PluginsController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\Admin\SystemLogController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\AssetsController;
use App\Http\Controllers\Auth\MapController;
use App\Http\Controllers\CatalogItemController;
use App\Http\Controllers\ClientsController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\CustomerFolderController;
use App\Http\Controllers\CustomerRecordController;
use App\Http\Controllers\CustomerSiteController;
use App\Http\Controllers\CustomerSiteDiagnosticsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiagnosticsController;
use App\Http\Controllers\DocumentFolderController;
use App\Http\Controllers\DocumentManageController;
use App\Http\Controllers\DocumentsController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\DocumentUploadController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InterventionReportsController;
use App\Http\Controllers\MonitoringReportsController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\Settings\ContractSectionsController;
use App\Http\Controllers\Settings\CustomerSitePositionsController;
use App\Http\Controllers\Settings\DocumentPlaceholdersController;
use App\Http\Controllers\Settings\SequencesController;
use App\Http\Controllers\Settings\TaxRatesController;
use App\Http\Controllers\Settings\WorkOrderOperationTemplateController;
use App\Http\Controllers\SharedDocumentController;
use App\Http\Controllers\SystemAlertWorkOrderController;
use App\Http\Controllers\WorkOrderActivityController;
use App\Http\Controllers\WorkOrdersController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

// Wizard di installazione: database (passo 1), plugin (passo 2) e creazione
// del root (passo 3), interamente da browser. Protetto da EnsureAppIsInstalled (vedi
// bootstrap/app.php) che reindirizza qui qualunque richiesta finché
// l'installazione non è completa, e dai controlli dentro InstallController
// che bloccano queste rotte per sempre una volta completata.
Route::get('/install', [InstallController::class, 'showDatabase'])->name('install.database');
Route::post('/install', [InstallController::class, 'storeDatabase'])->name('install.database.store');
Route::get('/install/plugins', [InstallController::class, 'showPlugins'])->name('install.plugins');
Route::post('/install/plugins', [InstallController::class, 'storePlugins'])->name('install.plugins.store');
Route::get('/install/admin', [InstallController::class, 'showAdmin'])->name('install.admin');
Route::post('/install/admin', [InstallController::class, 'storeAdmin'])->name('install.admin.store');

Route::middleware(['auth', 'verified'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/notifications/{notification}/open', [NotificationsController::class, 'open'])
        ->name('notifications.open');

    Route::post('/notifications/read-all', [NotificationsController::class, 'readAll'])
        ->name('notifications.read-all');

    /*
    |--------------------------------------------------------------------------
    | Solo root - mai sbloccabili tramite un'azione personalizzata, per non
    | rischiare che qualcuno si conceda da solo più potere di quanto un root
    | voglia davvero dare (gestione utenti = gestione dei permessi stessi).
    |--------------------------------------------------------------------------
    */
    Route::middleware('root')->group(function () {

        Route::get('/settings/work-order-operation-templates', [WorkOrderOperationTemplateController::class, 'index'])
            ->name('settings.work-order-operation-templates.index');
        Route::post('/settings/work-order-operation-templates', [WorkOrderOperationTemplateController::class, 'store'])
            ->name('settings.work-order-operation-templates.store');

        Route::get('/admin/users', [UsersController::class, 'index'])
            ->name('admin.users.index');

        Route::post('/admin/users', [UsersController::class, 'store'])
            ->name('admin.users.store');

        Route::post('/admin/users/{user}/resend-invite', [UsersController::class, 'resendInvite'])
            ->name('admin.users.resend-invite');

        Route::patch('/admin/users/{user}/role', [UsersController::class, 'updateRole'])
            ->name('admin.users.update-role');

        Route::delete('/admin/users/{user}', [UsersController::class, 'destroy'])
            ->name('admin.users.destroy');

        Route::get('/admin/roles', [RolesController::class, 'index'])
            ->name('admin.roles.index');

        Route::post('/admin/roles/reorder', [RolesController::class, 'reorder'])
            ->name('admin.roles.reorder');

        Route::get('/admin/roles/create', [RolesController::class, 'create'])
            ->name('admin.roles.create');

        Route::post('/admin/roles', [RolesController::class, 'store'])
            ->name('admin.roles.store');

        Route::get('/admin/roles/{role}/edit', [RolesController::class, 'edit'])
            ->name('admin.roles.edit');

        Route::put('/admin/roles/{role}', [RolesController::class, 'update'])
            ->name('admin.roles.update');

        Route::delete('/admin/roles/{role}', [RolesController::class, 'destroy'])
            ->name('admin.roles.destroy');

        Route::get('/admin/plugins', [PluginsController::class, 'index'])
            ->name('admin.plugins.index');

        Route::post('/admin/plugins/enable', [PluginsController::class, 'enable'])
            ->name('admin.plugins.enable');

        Route::post('/admin/plugins/disable', [PluginsController::class, 'disable'])
            ->name('admin.plugins.disable');

        Route::get('/system/logs', [SystemLogController::class, 'index'])
            ->name('system.logs.index');

    });

    /*
    |--------------------------------------------------------------------------
    | Ogni pagina gated dal permesso "modulo.azione" corrispondente (vedi
    | App\Support\PermissionCatalog). Il root bypassa tutto (Gate::before in
    | AppServiceProvider), un utente semplice vede solo ciò che le sue
    | "azioni" assegnate gli concedono.
    |--------------------------------------------------------------------------
    */

    Route::get('/clients/create', [ClientsController::class, 'create'])
        ->middleware('permission:clients.create')
        ->name('clients.create');

    Route::post('/clients', [ClientsController::class, 'store'])
        ->middleware('permission:clients.create')
        ->name('clients.store');

    Route::get('/clients/{customer}/edit', [ClientsController::class, 'edit'])
        ->middleware('permission:clients.edit')
        ->name('clients.edit');

    Route::put('/clients/{customer}', [ClientsController::class, 'update'])
        ->middleware('permission:clients.edit')
        ->name('clients.update');

    Route::patch('/clients/{customer}/sites/{site}/diagnostics', [CustomerSiteDiagnosticsController::class, 'update'])
        ->middleware('permission:clients.edit')
        ->name('clients.sites.diagnostics.update');

    Route::get('/clients', [ClientsController::class, 'index'])
        ->middleware('permission:clients.view')
        ->name('clients.index');

    Route::prefix('/clients/{customer}/folders')->name('customer-folders.')->group(function () {
        Route::get('/', [CustomerFolderController::class, 'index'])->name('index');
        Route::post('/folder', [CustomerFolderController::class, 'storeFolder'])->name('folder.store');
        Route::post('/file', [CustomerFolderController::class, 'storeFile'])->name('file.store');
        Route::get('/trash', [CustomerFolderController::class, 'trash'])->name('trash');
        Route::get('/items/{item}/download', [CustomerFolderController::class, 'download'])->whereNumber('item')->name('download');
        Route::patch('/items/{item}', [CustomerFolderController::class, 'rename'])->whereNumber('item')->name('rename');
        Route::delete('/items/{item}', [CustomerFolderController::class, 'destroy'])->whereNumber('item')->name('destroy');
        Route::post('/items/{item}/restore', [CustomerFolderController::class, 'restore'])->withTrashed()->whereNumber('item')->name('restore');
        Route::delete('/items/{item}/force', [CustomerFolderController::class, 'forceDestroy'])->withTrashed()->whereNumber('item')->name('force-destroy');
        Route::get('/items/{item}/permissions', [CustomerFolderController::class, 'permissions'])->whereNumber('item')->name('permissions');
        Route::put('/items/{item}/permissions', [CustomerFolderController::class, 'updatePermissions'])->whereNumber('item')->name('permissions.update');
        Route::get('/{folder}', [CustomerFolderController::class, 'show'])->whereNumber('folder')->name('show');
    });

    Route::get('/clients/{customer}/monitoring-reports', [MonitoringReportsController::class, 'index'])
        ->middleware('permission:monitoring_reports.view')
        ->name('monitoring-reports.index');

    Route::post('/clients/{customer}/monitoring-reports', [MonitoringReportsController::class, 'store'])
        ->middleware('permission:monitoring_reports.edit')
        ->name('monitoring-reports.store');

    Route::get('/clients/{customer}/monitoring-reports/{monitoringReport}/preview', [MonitoringReportsController::class, 'preview'])
        ->middleware('permission:monitoring_reports.view')
        ->name('monitoring-reports.preview');

    Route::get('/clients/{customer}/monitoring-reports/{monitoringReport}', [MonitoringReportsController::class, 'show'])
        ->middleware('permission:monitoring_reports.view')
        ->name('monitoring-reports.show');

    Route::post('/clients/{customer}/monitoring-reports/{monitoringReport}/approve', [MonitoringReportsController::class, 'approve'])
        ->middleware('permission:monitoring_reports.approve')
        ->name('monitoring-reports.approve');

    Route::post('/clients/{customer}/monitoring-reports/{monitoringReport}/send', [MonitoringReportsController::class, 'send'])
        ->middleware('permission:monitoring_reports.send')
        ->name('monitoring-reports.send');

    Route::get('/clients/{customer}', [ClientsController::class, 'show'])
        ->middleware('permission:clients.view')
        ->name('clients.show');

    // Scheda cliente: cronologia, note e attività (pagina React, risposte JSON).
    Route::prefix('/clients/{customer}/record')->name('clients.record.')->group(function () {
        Route::get('/', [CustomerRecordController::class, 'show'])->middleware('permission:clients.view')->name('show');

        Route::middleware('permission:clients.notes')->group(function () {
            Route::post('/notes', [CustomerRecordController::class, 'storeNote'])->name('notes.store');
            Route::delete('/notes/{note}', [CustomerRecordController::class, 'destroyNote'])->name('notes.destroy');
            Route::post('/activities', [CustomerRecordController::class, 'storeActivity'])->name('activities.store');
            Route::put('/activities/{activity}', [CustomerRecordController::class, 'updateActivity'])->name('activities.update');
            Route::patch('/activities/{activity}/completed', [CustomerRecordController::class, 'completeActivity'])->name('activities.complete');
            Route::delete('/activities/{activity}', [CustomerRecordController::class, 'destroyActivity'])->name('activities.destroy');
        });
    });

    Route::middleware('permission:clients.edit')->scopeBindings()->group(function () {
        Route::post('/clients/{customer}/sites', [CustomerSiteController::class, 'store'])->name('clients.sites.store');
        Route::put('/clients/{customer}/sites/{site}', [CustomerSiteController::class, 'update'])->name('clients.sites.update');
        Route::delete('/clients/{customer}/sites/{site}', [CustomerSiteController::class, 'destroy'])->name('clients.sites.destroy');
    });

    Route::prefix('/clients/{customer}/sites/{site}/services/{assignment}/contracts')->name('contracts.')->scopeBindings()->group(function () {
        Route::get('/', [ContractController::class, 'index'])->middleware('permission:documents.view')->name('index');
        Route::post('/', [ContractController::class, 'store'])->middleware('permission:documents.create')->name('store');
    });

    Route::prefix('/clients/{customer}/quotes')->name('quotes.')->group(function () {
        Route::get('/', [QuoteController::class, 'index'])->middleware('permission:documents.view')->name('index');
        Route::post('/', [QuoteController::class, 'store'])->middleware('permission:documents.create')->name('store');
        Route::post('/{quote}/order', [QuoteController::class, 'convert'])->middleware('permission:documents.create')->name('order');
        Route::put('/{quote}/number', [QuoteController::class, 'updateNumber'])->middleware('permission:documents.create')->name('number.update');
    });

    Route::get('/documents', [DocumentsController::class, 'index'])->middleware('permission:documents.view')->name('documents.index');
    Route::get('/documents/upload', [DocumentUploadController::class, 'create'])->middleware('permission:documents.create')->name('documents.upload.create');
    Route::post('/documents/upload', [DocumentUploadController::class, 'store'])->middleware('permission:documents.create')->name('documents.upload.store');
    Route::get('/documents/unassigned', [DocumentUploadController::class, 'unassigned'])->middleware('permission:documents.create')->name('documents.unassigned');
    Route::post('/documents/{document}/associate', [DocumentUploadController::class, 'associate'])->middleware('permission:documents.create')->name('documents.associate');

    Route::prefix('/document-folders')->name('document-folders.')->middleware('permission:documents.organize')->group(function () {
        Route::get('/', [DocumentFolderController::class, 'index'])->name('index');
        Route::post('/', [DocumentFolderController::class, 'store'])->name('store');
        Route::put('/{folder}', [DocumentFolderController::class, 'update'])->name('update');
        Route::delete('/{folder}', [DocumentFolderController::class, 'destroy'])->name('destroy');
    });
    Route::prefix('/documents/{document}')->name('documents.')->scopeBindings()->group(function () {
        Route::get('/', [DocumentManageController::class, 'show'])->whereNumber('document')->middleware('permission:documents.view')->name('show');
        Route::put('/', [DocumentManageController::class, 'update'])->middleware('permission:documents.organize')->name('update');
        Route::post('/versions', [DocumentManageController::class, 'storeVersion'])->middleware('permission:documents.create')->name('versions.store');
        Route::post('/links', [DocumentManageController::class, 'storeLink'])->middleware('permission:documents.organize')->name('links.store');
        Route::delete('/links/{link}', [DocumentManageController::class, 'destroyLink'])->middleware('permission:documents.organize')->name('links.destroy');
        Route::post('/shares', [DocumentManageController::class, 'share'])->middleware('permission:documents.share')->name('shares.store');
        Route::delete('/shares/{shareLink}', [DocumentManageController::class, 'revoke'])->middleware('permission:documents.share')->name('shares.destroy');
        Route::post('/regenerate', [ContractController::class, 'regenerate'])->middleware('permission:documents.create')->name('regenerate');
        Route::get('/versions/{version}/download', [ContractController::class, 'download'])->middleware('permission:documents.view')->name('versions.download');
        Route::post('/versions/{version}/void', [ContractController::class, 'void'])->middleware('permission:documents.void')->name('versions.void');
        Route::post('/versions/{version}/email', [ContractController::class, 'email'])->middleware('permission:documents.create')->name('versions.email');
    });

    Route::prefix('/document-templates')->name('document-templates.')->middleware('permission:documents.templates_manage')->group(function () {
        Route::get('/', [DocumentTemplateController::class, 'index'])->name('index');
        Route::post('/', [DocumentTemplateController::class, 'store'])->name('store');
        Route::put('/{template}', [DocumentTemplateController::class, 'update'])->name('update');
    });

    Route::prefix('/settings/contract-sections')->name('settings.contract-sections.')->middleware('permission:documents.templates_manage')->group(function () {
        Route::get('/', [ContractSectionsController::class, 'index'])->name('index');
        Route::post('/', [ContractSectionsController::class, 'store'])->name('store');
        Route::put('/{section}', [ContractSectionsController::class, 'update'])->name('update');
        Route::delete('/{section}', [ContractSectionsController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('/catalog')->name('catalog.')->group(function () {
        Route::get('/', [CatalogItemController::class, 'index'])->middleware('permission:catalog.view')->name('index');
        Route::get('/create', [CatalogItemController::class, 'create'])->middleware('permission:catalog.create')->name('create');
        Route::post('/', [CatalogItemController::class, 'store'])->middleware('permission:catalog.create')->name('store');
        Route::get('/{item}/edit', [CatalogItemController::class, 'edit'])->middleware('permission:catalog.edit')->name('edit');
        Route::put('/{item}', [CatalogItemController::class, 'update'])->middleware('permission:catalog.edit')->name('update');
        Route::delete('/{item}', [CatalogItemController::class, 'destroy'])->middleware('permission:catalog.delete')->name('destroy');
    });

    Route::prefix('/settings/tax-rates')->name('settings.tax-rates.')->middleware('permission:tax_rates.edit')->group(function () {
        Route::get('/', [TaxRatesController::class, 'index'])->name('index');
        Route::post('/', [TaxRatesController::class, 'store'])->name('store');
        Route::put('/{taxRate}', [TaxRatesController::class, 'update'])->name('update');
    });

    Route::prefix('/settings/sequences')->name('settings.sequences.')->middleware('permission:sequences.edit')->group(function () {
        Route::get('/', [SequencesController::class, 'index'])->name('index');
        Route::put('/{key}', [SequencesController::class, 'update'])->name('update');
    });

    Route::prefix('/settings/document-placeholders')->name('settings.document-placeholders.')->middleware('permission:documents.templates_manage')->group(function () {
        Route::get('/', [DocumentPlaceholdersController::class, 'index'])->name('index');
        Route::post('/', [DocumentPlaceholdersController::class, 'store'])->name('store');
        Route::put('/{placeholder}', [DocumentPlaceholdersController::class, 'update'])->name('update');
        Route::delete('/{placeholder}', [DocumentPlaceholdersController::class, 'destroy'])->name('destroy');
    });

    Route::post('/work-orders', [WorkOrdersController::class, 'store'])
        ->middleware('permission:work_orders.assign')
        ->name('work-orders.store');

    Route::delete('/work-orders/{workOrder}', [WorkOrdersController::class, 'destroy'])
        ->whereNumber('workOrder')
        ->middleware('permission:work_orders.delete')
        ->name('work-orders.destroy');

    Route::patch('/work-orders/{workOrder}', [WorkOrdersController::class, 'update'])
        ->middleware('permission:work_orders.assign')
        ->name('work-orders.update');

    Route::get('/work-orders', [WorkOrdersController::class, 'index'])
        ->middleware('permission:work_orders.view')
        ->name('work-orders.index');

    Route::get('/work-orders/calendar', [WorkOrdersController::class, 'calendar'])
        ->middleware('permission:work_orders.view')
        ->name('work-orders.calendar');

    Route::get('/work-orders/{workOrder}', [WorkOrderActivityController::class, 'show'])
        ->whereNumber('workOrder')
        ->middleware('permission:work_orders.view')
        ->name('work-orders.show');

    Route::prefix('/work-orders/{workOrder}')->whereNumber('workOrder')->name('work-orders.')->middleware('permission:work_orders.log')->scopeBindings()->group(function () {
        Route::post('/timer/start', [WorkOrderActivityController::class, 'startTimer'])->name('timer.start');
        Route::post('/timer/stop', [WorkOrderActivityController::class, 'stopTimer'])->name('timer.stop');
        Route::post('/time-entries', [WorkOrderActivityController::class, 'storeTimeEntry'])->name('time-entries.store');
        Route::post('/notes', [WorkOrderActivityController::class, 'storeNote'])->name('notes.store');
    });

    Route::get('/work-orders/{workOrder}/attachments/{attachment}', [WorkOrderActivityController::class, 'downloadAttachment'])
        ->whereNumber('workOrder')
        ->scopeBindings()
        ->middleware('permission:work_orders.view')
        ->name('work-orders.attachments.download');

    // Nessun middleware 'permission:...' qui: quale permesso serve dipende
    // dallo stato di destinazione (e di partenza) della richiesta, non è
    // statico come sulle altre rotte - vedi il controllo dentro
    // WorkOrdersController::updateStatus().
    Route::patch('/work-orders/{workOrder}/status', [WorkOrdersController::class, 'updateStatus'])
        ->name('work-orders.update-status');

    Route::patch('/work-orders/{workOrder}/reopen', [WorkOrdersController::class, 'reopen'])
        ->middleware('permission:work_orders.complete')
        ->name('work-orders.reopen');

    Route::get('/work-orders/{workOrder}/report/create', [InterventionReportsController::class, 'create'])
        ->middleware('permission:intervention_reports.create')
        ->name('intervention-reports.create');

    Route::post('/work-orders/{workOrder}/report', [InterventionReportsController::class, 'store'])
        ->middleware('permission:intervention_reports.create')
        ->name('intervention-reports.store');

    Route::get('/clients/{customer}/diagnostics', [DiagnosticsController::class, 'show'])
        ->middleware('permission:diagnostics.view')
        ->name('diagnostics.show');

    Route::post('/system-alerts/{systemAlert}/work-order', [SystemAlertWorkOrderController::class, 'store'])
        ->middleware('permission:work_orders.assign')
        ->name('system-alerts.work-order');

    Route::get('/assets', [AssetsController::class, 'index'])
        ->middleware('permission:assets.view')
        ->name('assets.index');

    Route::get('/map', [MapController::class, 'map'])
        ->middleware('permission:map.view')
        ->name('map');

    // Posizioni sedi
    Route::get('/settings/customer-site-positions', [CustomerSitePositionsController::class, 'index'])
        ->middleware('permission:site_positions.view')
        ->name('settings.customer-site-positions.index');

    Route::patch('/settings/customer-site-positions/{site}', [CustomerSitePositionsController::class, 'update'])
        ->middleware('permission:site_positions.edit')
        ->name('settings.customer-site-positions.update');

    Route::post('/settings/customer-site-positions/{site}/geocode', [CustomerSitePositionsController::class, 'geocode'])
        ->middleware('permission:site_positions.edit')
        ->name('settings.customer-site-positions.geocode');

    /*
    |--------------------------------------------------------------------------
    | Sempre accessibili a chiunque sia autenticato (nessun dato di modulo)
    |--------------------------------------------------------------------------
    */

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

});

require __DIR__.'/auth.php';

// File condivisi: senza accesso, protetti dal token, dal CSRF e da un limite di richieste.
Route::middleware('throttle:20,1')->prefix('/share')->name('documents.share.')->group(function () {
    Route::get('/{token}', [SharedDocumentController::class, 'show'])->name('show');
    Route::post('/{token}', [SharedDocumentController::class, 'download'])->name('download');
});
