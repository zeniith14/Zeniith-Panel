<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Infrastruttura secondo il modello operativo del vecchio pannello:
 * POP (sede fisica) -> rack -> nodi (apparati) -> porte, con link tra porte,
 * uplink e BRAS/NAS. Le vecchie tabelle `infrastructure_*` NON vengono toccate
 * né cancellate: i dati vengono copiati nelle nuove tabelle `infra_*` e le
 * vecchie restano come archivio.
 *
 * Mappatura dei dati esistenti:
 *  - vecchio "nodo" (sede)        -> POP
 *  - vecchio "POP" (sotto-sede)   -> confluisce nel POP del suo nodo (annotato nelle note);
 *                                    rack, uplink e BRAS che lo usavano puntano al POP
 *  - porte del vecchio nodo       -> porte di un apparato "Apparato <sede>" creato per l'occasione
 *  - vecchi link con porte        -> link tra porte; senza porte -> uplink tra due POP
 *  - vecchi uplink                -> uplink con provider
 */
return new class extends Migration
{
    private const STATUS = ['active' => 'active', 'maintenance' => 'maintenance', 'inactive' => 'retired'];

    public function up(): void
    {
        Schema::create('infra_pops', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('province')->nullable();
            $table->string('country')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('infra_racks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('infra_pop_id')->nullable()->constrained('infra_pops')->restrictOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('location_label')->nullable();
            $table->unsignedSmallInteger('rack_units')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('infra_nodes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('node_type', 30)->default('router');
            $table->foreignId('infra_pop_id')->nullable()->constrained('infra_pops')->restrictOnDelete();
            $table->foreignId('infra_rack_id')->nullable()->constrained('infra_racks')->restrictOnDelete();
            $table->string('vendor')->nullable();
            $table->string('model')->nullable();
            $table->string('management_ip', 45)->nullable();
            $table->string('loopback_ip', 45)->nullable();
            $table->string('location')->nullable();
            $table->string('status', 20)->default('active');
            $table->json('metadata_json')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('infra_node_ports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('infra_node_id')->constrained('infra_nodes')->cascadeOnDelete();
            $table->string('name');
            $table->string('label')->nullable();
            $table->string('port_type', 20)->default('ethernet');
            $table->string('status', 20)->default('available');
            $table->string('speed')->nullable();
            $table->string('vlan')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->unique(['infra_node_id', 'name']);
        });

        Schema::create('infra_links', function (Blueprint $table): void {
            $table->id();
            // Una porta può stare in un solo link, su un solo lato.
            $table->foreignId('source_port_id')->nullable()->unique()->constrained('infra_node_ports')->restrictOnDelete();
            $table->foreignId('target_port_id')->nullable()->unique()->constrained('infra_node_ports')->restrictOnDelete();
            $table->foreignId('source_node_id')->nullable()->constrained('infra_nodes')->restrictOnDelete();
            $table->foreignId('target_node_id')->nullable()->constrained('infra_nodes')->restrictOnDelete();
            $table->string('link_type', 30)->default('ethernet');
            $table->string('access_type', 30)->nullable();
            $table->string('relationship_role', 30)->nullable();
            $table->string('topology_tier', 30)->nullable();
            $table->string('propagation_domain', 30)->nullable();
            $table->boolean('is_customer_edge')->default(false);
            $table->string('status', 20)->default('active');
            $table->string('capacity')->nullable();
            $table->string('medium')->nullable();
            $table->string('vlan')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();
        });

        Schema::create('infra_uplinks', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->foreignId('source_node_id')->nullable()->constrained('infra_nodes')->restrictOnDelete();
            $table->foreignId('target_node_id')->nullable()->constrained('infra_nodes')->restrictOnDelete();
            $table->foreignId('source_pop_id')->nullable()->constrained('infra_pops')->restrictOnDelete();
            $table->foreignId('target_pop_id')->nullable()->constrained('infra_pops')->restrictOnDelete();
            $table->string('medium')->nullable();
            $table->unsignedInteger('capacity_mbps')->nullable();
            $table->string('provider')->nullable();
            $table->string('circuit_code')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('network_access_servers', function (Blueprint $table): void {
            $table->foreignId('infra_pop_id')->nullable()->after('id')->constrained('infra_pops')->restrictOnDelete();
            $table->string('code')->nullable()->unique()->after('infra_pop_id');
            $table->string('vendor')->nullable();
            $table->string('model')->nullable();
            $table->string('device_type', 30)->default('mikrotik');
            $table->unsignedInteger('api_port')->nullable();
            $table->string('api_username')->nullable();
            $table->text('api_password')->nullable();
            $table->boolean('api_ssl')->default(false);
        });

        $this->copyLegacyData();

        if (Schema::hasColumn('network_access_servers', 'infrastructure_pop_id')) {
            Schema::table('network_access_servers', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('infrastructure_pop_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('network_access_servers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('infra_pop_id');
            $table->dropColumn(['code', 'vendor', 'model', 'device_type', 'api_port', 'api_username', 'api_password', 'api_ssl']);
        });
        Schema::dropIfExists('infra_uplinks');
        Schema::dropIfExists('infra_links');
        Schema::dropIfExists('infra_node_ports');
        Schema::dropIfExists('infra_nodes');
        Schema::dropIfExists('infra_racks');
        Schema::dropIfExists('infra_pops');
    }

    private function copyLegacyData(): void
    {
        if (! Schema::hasTable('infrastructure_nodes')) {
            return;
        }

        DB::transaction(function (): void {
            $now = now();
            $popByOldNode = [];
            $popByOldPop = [];
            $deviceByOldNode = [];
            $portMap = [];

            foreach (DB::table('infrastructure_nodes')->orderBy('id')->get() as $node) {
                $popByOldNode[$node->id] = DB::table('infra_pops')->insertGetId([
                    'name' => $node->name,
                    'slug' => $this->uniqueSlug('infra_pops', $node->code ?: $node->name),
                    'address' => $node->address, 'city' => $node->city, 'country' => 'Italia',
                    'latitude' => $node->latitude, 'longitude' => $node->longitude,
                    'status' => self::STATUS[$node->status] ?? 'active',
                    'notes' => $node->notes, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach (DB::table('infrastructure_pops')->orderBy('id')->get() as $oldPop) {
                $newPop = $popByOldNode[$oldPop->infrastructure_node_id] ?? null;
                $popByOldPop[$oldPop->id] = $newPop;
                if ($newPop !== null) {
                    $line = "POP originale: {$oldPop->code} - {$oldPop->name}";
                    DB::table('infra_pops')->where('id', $newPop)->update([
                        'notes' => trim((string) DB::table('infra_pops')->where('id', $newPop)->value('notes')."\n".$line),
                    ]);
                }
            }

            foreach (DB::table('infrastructure_racks')->orderBy('id')->get() as $rack) {
                DB::table('infra_racks')->insert([
                    'infra_pop_id' => $popByOldPop[$rack->infrastructure_pop_id] ?? null,
                    'name' => $rack->name, 'rack_units' => $rack->units_total,
                    'status' => self::STATUS[$rack->status] ?? 'active',
                    'notes' => trim((string) $rack->notes."\nUnità usate: {$rack->units_used}"),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            $usedPorts = DB::table('infrastructure_links')->pluck('source_port_id')
                ->merge(DB::table('infrastructure_links')->pluck('destination_port_id'))->filter()->all();

            foreach (DB::table('infrastructure_node_ports')->orderBy('id')->get() as $port) {
                $siteNode = $port->infrastructure_node_id;
                $deviceByOldNode[$siteNode] ??= DB::table('infra_nodes')->insertGetId([
                    'name' => 'Apparato '.DB::table('infrastructure_nodes')->where('id', $siteNode)->value('name'),
                    'slug' => $this->uniqueSlug('infra_nodes', 'apparato-'.DB::table('infrastructure_nodes')->where('id', $siteNode)->value('code')),
                    'node_type' => 'router', 'infra_pop_id' => $popByOldNode[$siteNode] ?? null,
                    'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
                ]);
                $portMap[$port->id] = DB::table('infra_node_ports')->insertGetId([
                    'infra_node_id' => $deviceByOldNode[$siteNode], 'name' => $port->name,
                    'port_type' => in_array($port->port_type, ['ethernet', 'sfp', 'sfp_plus', 'qsfp'], true) ? $port->port_type : 'other',
                    'status' => $port->status !== 'enabled' ? 'disabled' : (in_array($port->id, $usedPorts, true) ? 'used' : 'available'),
                    'speed' => $port->speed_mbps ? $port->speed_mbps.' Mbps' : null,
                    'description' => $port->description, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach (DB::table('infrastructure_links')->orderBy('id')->get() as $link) {
                $status = self::STATUS[$link->status] ?? 'active';
                if ($link->source_port_id && $link->destination_port_id && isset($portMap[$link->source_port_id], $portMap[$link->destination_port_id])) {
                    DB::table('infra_links')->insert([
                        'source_port_id' => $portMap[$link->source_port_id], 'target_port_id' => $portMap[$link->destination_port_id],
                        'source_node_id' => DB::table('infra_node_ports')->where('id', $portMap[$link->source_port_id])->value('infra_node_id'),
                        'target_node_id' => DB::table('infra_node_ports')->where('id', $portMap[$link->destination_port_id])->value('infra_node_id'),
                        'link_type' => $link->medium, 'medium' => $link->medium, 'capacity' => $link->capacity_mbps.' Mbps',
                        'status' => $status === 'retired' ? 'disabled' : $status,
                        'description' => trim($link->name."\n".$link->notes), 'created_at' => $now, 'updated_at' => $now,
                    ]);

                    continue;
                }
                DB::table('infra_uplinks')->insert([
                    'name' => $link->name, 'source_pop_id' => $popByOldPop[$link->source_pop_id] ?? null,
                    'target_pop_id' => $popByOldPop[$link->destination_pop_id] ?? null,
                    'medium' => $link->medium, 'capacity_mbps' => $link->capacity_mbps, 'status' => $status,
                    'notes' => $link->notes, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach (DB::table('infrastructure_uplinks')->orderBy('id')->get() as $uplink) {
                DB::table('infra_uplinks')->insert([
                    'name' => $uplink->reference ?: $uplink->provider, 'source_pop_id' => $popByOldPop[$uplink->infrastructure_pop_id] ?? null,
                    'medium' => $uplink->handoff_type, 'capacity_mbps' => $uplink->capacity_mbps, 'provider' => $uplink->provider,
                    'circuit_code' => $uplink->reference, 'status' => self::STATUS[$uplink->status] ?? 'active',
                    'notes' => $uplink->notes, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            foreach (DB::table('network_access_servers')->orderBy('id')->get() as $nas) {
                DB::table('network_access_servers')->where('id', $nas->id)->update([
                    'infra_pop_id' => $popByOldPop[$nas->infrastructure_pop_id] ?? null,
                    'code' => $this->uniqueSlug('network_access_servers', $nas->name, 'code'),
                ]);
            }
        });
    }

    private function uniqueSlug(string $table, string $base, string $column = 'slug'): string
    {
        $slug = Str::slug($base) ?: 'item';
        $candidate = $slug;
        $i = 2;
        while (DB::table($table)->where($column, $candidate)->exists()) {
            $candidate = $slug.'-'.$i++;
        }

        return $candidate;
    }
};
