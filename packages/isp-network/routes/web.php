<?php

use Illuminate\Support\Facades\Route;
use Modules\IspNetwork\Http\Controllers\FreeRadiusSettingsController;
use Modules\IspNetwork\Http\Controllers\InfrastructureLinkController;
use Modules\IspNetwork\Http\Controllers\InfrastructureNodeController;
use Modules\IspNetwork\Http\Controllers\InfrastructureNodePortController;
use Modules\IspNetwork\Http\Controllers\InfrastructurePopController;
use Modules\IspNetwork\Http\Controllers\InfrastructureRackController;
use Modules\IspNetwork\Http\Controllers\InfrastructureUplinkController;
use Modules\IspNetwork\Http\Controllers\IpInventoryController;
use Modules\IspNetwork\Http\Controllers\NetworkBrasController;
use Modules\IspNetwork\Http\Controllers\NetworkKitController;
use Modules\IspNetwork\Http\Controllers\NetworkStatusController;

Route::middleware(['web', 'auth', 'verified'])->group(function () {
    Route::get('/network-status', [NetworkStatusController::class, 'index'])
        ->middleware('permission:network_status.view')
        ->name('network-status.index');

    // FreeRADIUS
    Route::get('/settings/integrations/freeradius', [FreeRadiusSettingsController::class, 'index'])
        ->middleware('permission:freeradius_settings.view')
        ->name('settings.freeradius');

    Route::post('/settings/integrations/freeradius/save', [FreeRadiusSettingsController::class, 'save'])
        ->middleware('permission:freeradius_settings.edit')
        ->name('settings.freeradius.save');

    Route::post('/settings/integrations/freeradius/test', [FreeRadiusSettingsController::class, 'test'])
        ->middleware('permission:freeradius_settings.edit')
        ->name('settings.freeradius.test');

    Route::delete('/settings/integrations/freeradius/{server}', [FreeRadiusSettingsController::class, 'destroy'])
        ->middleware('permission:freeradius_settings.delete')
        ->name('settings.freeradius.destroy');

    Route::prefix('/settings/infrastructure')->name('infrastructure.')->scopeBindings()->group(function () {
        // Lettura: elenchi
        Route::middleware('permission:network.view')->group(function () {
            Route::get('/pops', [InfrastructurePopController::class, 'index'])->name('pops.index');
            Route::get('/racks', [InfrastructureRackController::class, 'index'])->name('racks.index');
            Route::get('/nodes', [InfrastructureNodeController::class, 'index'])->name('nodes.index');
            Route::get('/nodes/{node}/ports', [InfrastructureNodePortController::class, 'index'])->name('nodes.ports.index');
            Route::get('/uplinks', [InfrastructureUplinkController::class, 'index'])->name('uplinks.index');
            Route::get('/links', [InfrastructureLinkController::class, 'index'])->name('links.index');
            Route::get('/bras', [NetworkBrasController::class, 'index'])->name('bras.index');
        });

        // Gestione: creazione, modifica, eliminazione
        Route::middleware('permission:network.manage')->group(function () {
            Route::get('/pops/create', [InfrastructurePopController::class, 'create'])->name('pops.create');
            Route::post('/pops', [InfrastructurePopController::class, 'store'])->name('pops.store');
            Route::get('/pops/{pop}/edit', [InfrastructurePopController::class, 'edit'])->name('pops.edit');
            Route::put('/pops/{pop}', [InfrastructurePopController::class, 'update'])->name('pops.update');
            Route::delete('/pops/{pop}', [InfrastructurePopController::class, 'destroy'])->name('pops.destroy');

            Route::get('/racks/create', [InfrastructureRackController::class, 'create'])->name('racks.create');
            Route::post('/racks', [InfrastructureRackController::class, 'store'])->name('racks.store');
            Route::get('/racks/{rack}/edit', [InfrastructureRackController::class, 'edit'])->name('racks.edit');
            Route::put('/racks/{rack}', [InfrastructureRackController::class, 'update'])->name('racks.update');
            Route::delete('/racks/{rack}', [InfrastructureRackController::class, 'destroy'])->name('racks.destroy');

            Route::get('/nodes/create', [InfrastructureNodeController::class, 'create'])->name('nodes.create');
            Route::post('/nodes', [InfrastructureNodeController::class, 'store'])->name('nodes.store');
            Route::get('/nodes/{node}/edit', [InfrastructureNodeController::class, 'edit'])->name('nodes.edit');
            Route::put('/nodes/{node}', [InfrastructureNodeController::class, 'update'])->name('nodes.update');
            Route::delete('/nodes/{node}', [InfrastructureNodeController::class, 'destroy'])->name('nodes.destroy');

            Route::get('/nodes/{node}/ports/create', [InfrastructureNodePortController::class, 'create'])->name('nodes.ports.create');
            Route::post('/nodes/{node}/ports', [InfrastructureNodePortController::class, 'store'])->name('nodes.ports.store');
            Route::get('/nodes/{node}/ports/{port}/edit', [InfrastructureNodePortController::class, 'edit'])->name('nodes.ports.edit');
            Route::put('/nodes/{node}/ports/{port}', [InfrastructureNodePortController::class, 'update'])->name('nodes.ports.update');
            Route::delete('/nodes/{node}/ports/{port}', [InfrastructureNodePortController::class, 'destroy'])->name('nodes.ports.destroy');

            Route::get('/uplinks/create', [InfrastructureUplinkController::class, 'create'])->name('uplinks.create');
            Route::post('/uplinks', [InfrastructureUplinkController::class, 'store'])->name('uplinks.store');
            Route::get('/uplinks/{uplink}/edit', [InfrastructureUplinkController::class, 'edit'])->name('uplinks.edit');
            Route::put('/uplinks/{uplink}', [InfrastructureUplinkController::class, 'update'])->name('uplinks.update');
            Route::delete('/uplinks/{uplink}', [InfrastructureUplinkController::class, 'destroy'])->name('uplinks.destroy');

            Route::get('/links/create', [InfrastructureLinkController::class, 'create'])->name('links.create');
            Route::post('/links', [InfrastructureLinkController::class, 'store'])->name('links.store');
            Route::get('/links/{link}/edit', [InfrastructureLinkController::class, 'edit'])->name('links.edit');
            Route::put('/links/{link}', [InfrastructureLinkController::class, 'update'])->name('links.update');
            Route::delete('/links/{link}', [InfrastructureLinkController::class, 'destroy'])->name('links.destroy');

            Route::get('/bras/create', [NetworkBrasController::class, 'create'])->name('bras.create');
            Route::post('/bras', [NetworkBrasController::class, 'store'])->name('bras.store');
            Route::get('/bras/{bras}/edit', [NetworkBrasController::class, 'edit'])->name('bras.edit');
            Route::put('/bras/{bras}', [NetworkBrasController::class, 'update'])->name('bras.update');
            Route::post('/bras/{bras}/toggle', [NetworkBrasController::class, 'toggle'])->name('bras.toggle');
            Route::post('/bras/{bras}/test-connection', [NetworkBrasController::class, 'testConnection'])->name('bras.test-connection');
            Route::delete('/bras/{bras}', [NetworkBrasController::class, 'destroy'])->name('bras.destroy');
            Route::post('/bras/{bras}/management-ips', [NetworkKitController::class, 'storeManagementIp'])->name('management-ips.store');
            Route::delete('/bras/{bras}/management-ips/{managementIp}', [NetworkKitController::class, 'destroyManagementIp'])->name('management-ips.destroy');

            Route::post('/kits', [NetworkKitController::class, 'store'])->name('kits.store');
            Route::put('/kits/{kit}', [NetworkKitController::class, 'update'])->name('kits.update');
            Route::delete('/kits/{kit}', [NetworkKitController::class, 'destroy'])->name('kits.destroy');
        });
    });

    Route::prefix('/settings/ip-inventory')->name('ip-inventory.')->group(function () {
        Route::get('/', [IpInventoryController::class, 'index'])->middleware('permission:ip_inventory.view')->name('index');

        Route::middleware('permission:ip_inventory.edit')->group(function () {
            Route::get('/blocks/create', [IpInventoryController::class, 'createBlock'])->name('blocks.create');
            Route::post('/blocks', [IpInventoryController::class, 'storeBlock'])->name('blocks.store');
            Route::get('/blocks/{block}/edit', [IpInventoryController::class, 'editBlock'])->name('blocks.edit');
            Route::put('/blocks/{block}', [IpInventoryController::class, 'updateBlock'])->name('blocks.update');
            Route::delete('/blocks/{block}', [IpInventoryController::class, 'destroyBlock'])->name('blocks.destroy');

            Route::get('/subnets/create', [IpInventoryController::class, 'createSubnet'])->name('subnets.create');
            Route::post('/subnets', [IpInventoryController::class, 'storeSubnet'])->name('subnets.store');
            Route::get('/subnets/{subnet}/edit', [IpInventoryController::class, 'editSubnet'])->name('subnets.edit');
            Route::put('/subnets/{subnet}', [IpInventoryController::class, 'updateSubnet'])->name('subnets.update');
            Route::delete('/subnets/{subnet}', [IpInventoryController::class, 'destroySubnet'])->name('subnets.destroy');
        });

        Route::middleware('permission:ipam.assign')->group(function () {
            Route::get('/assign', [IpInventoryController::class, 'assignForm'])->name('assign.form');
            Route::post('/assign', [IpInventoryController::class, 'assign'])->name('assign');
            Route::post('/assignments/{ipAssignment}/release', [IpInventoryController::class, 'releaseAssignment'])->name('assignments.release');
        });
    });
    Route::patch('/settings/ip-inventory/subnets/{subnet}/pool', [NetworkKitController::class, 'updateSubnetPool'])->middleware('permission:network.manage')->name('ip-inventory.subnets.pool');
});
