<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\Plugins\PluginRepository;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Utenti di prova con password nota: chiunque potrebbe entrare.
        if (app()->isProduction()) {
            throw new RuntimeException('I dati di prova non si caricano in produzione: usa solo --class=PermissionSeeder.');
        }

        // I permessi devono esistere prima di poter creare azioni che li
        // usano (vedi PermissionCatalog per l'elenco completo).
        $this->call(PermissionSeeder::class);

        // Utente root di sviluppo - già verificato, per poter testare subito
        // Gestione utenti senza doversi promuovere a mano con
        // "php artisan user:make-root".
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'root',
        ]);

        // Azione demo "Tecnico": solo la parte operativa (clienti in sola
        // lettura, ordini di lavoro, rapporti di intervento) - niente
        // credenziali di rete, audit, fatturazione o impostazioni.
        $tecnico = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);
        $tecnico->syncPermissions(array_intersect([
            'clients.view',
            'work_orders.view',
            'work_orders.move_status',
            'work_orders.complete',
            'work_orders.log',
            'intervention_reports.create',
            'assets.view',
            'network_status.view',
            'map.view',
        ], PermissionCatalog::allPermissionNames()));

        // Un secondo utente di prova con l'azione "Tecnico" sopra, per
        // testare la vista "limitata" senza dover creare un account apposta.
        $tecnicoDemo = User::factory()->create([
            'name' => 'Tecnico Demo',
            'email' => 'tecnico@example.com',
            'role' => 'user',
        ]);
        $tecnicoDemo->assignRole($tecnico);

        // 20 clienti finti, ognuno con 1 o 2 sedi collegate (dati di sviluppo).
        // Nota: si usa ->for($customer) invece di lasciare che la factory
        // di CustomerSite risolva da sola 'customer_id' (Customer::factory()
        // nella definition), perché altrimenti Eloquent creerebbe un cliente
        // "fantasma" extra per ogni sede generata.
        Customer::factory()
            ->count(20)
            ->create()
            ->each(function (Customer $customer) {
                CustomerSite::factory()
                    ->count(fake()->numberBetween(1, 2))
                    ->for($customer)
                    ->create();
            });

        $this->call([
            SiteAssignmentSeeder::class,
            WorkOrderSeeder::class,
            ...(app(PluginRepository::class)->isEnabled('panel/isp-network') ? [IpNetworkSeeder::class] : []),
            AssetInventorySeeder::class,
            NetworkDiagnosticsSeeder::class,
        ]);
    }
}
