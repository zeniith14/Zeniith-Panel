<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_stages', function (Blueprint $table) {
            $table->id();
            // Valore salvato in leads.stage: non cambia quando si rinomina la fase.
            $table->string('key', 40)->unique();
            $table->string('name');
            $table->unsignedInteger('position');
            // Probabilità di chiusura, per le previsioni.
            $table->unsignedTinyInteger('probability');
            // open, won, lost: vinte e perse sono fisse.
            $table->string('kind', 10)->default('open');
            $table->timestamps();
        });

        $now = now();
        DB::table('crm_stages')->insert(array_map(
            fn (array $row): array => [...$row, 'created_at' => $now, 'updated_at' => $now],
            [
                ['key' => 'new', 'name' => 'Nuovo', 'position' => 1, 'probability' => 10, 'kind' => 'open'],
                ['key' => 'qualified', 'name' => 'Qualificato', 'position' => 2, 'probability' => 30, 'kind' => 'open'],
                ['key' => 'proposal', 'name' => 'Proposta', 'position' => 3, 'probability' => 60, 'kind' => 'open'],
                ['key' => 'won', 'name' => 'Vinto', 'position' => 1000, 'probability' => 100, 'kind' => 'won'],
                ['key' => 'lost', 'name' => 'Perso', 'position' => 1001, 'probability' => 0, 'kind' => 'lost'],
            ],
        ));

        Schema::table('leads', function (Blueprint $table) {
            $table->index(['owner_id', 'stage'], 'leads_owner_stage_index');
        });

        $this->keepWhatRolesAlreadySaw();
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex('leads_owner_stage_index');
        });
        Schema::dropIfExists('crm_stages');
    }

    /**
     * Prima "leads.view" mostrava tutta la pipeline; ora mostra solo i propri.
     * Chi l'aveva riceve "leads.view_all", così nessuno perde dati di vista.
     */
    private function keepWhatRolesAlreadySaw(): void
    {
        $view = Permission::query()->where('name', 'leads.view')->where('guard_name', 'web')->first();
        if ($view === null) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $all = Permission::findOrCreate('leads.view_all', 'web');

        $view->roles->each->givePermissionTo($all);
        $view->users->each->givePermissionTo($all);
    }
};
