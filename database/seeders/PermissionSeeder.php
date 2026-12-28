<?php

namespace Database\Seeders;

use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

/**
 * Crea (idempotente: firstOrCreate) tutti i permessi elencati in
 * PermissionCatalog. Non crea nessun ruolo/azione: quelli li crea un root
 * dalla UI di Gestione utenti, questo seeder si occupa solo di far esistere
 * i "mattoncini" da cui comporli.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionCatalog::allPermissionNames() as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
    }
}
