<?php

use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sposta in external_identifiers i codici Danea delle installazioni esistenti e toglie
 * le colonne da clienti e sedi. Sta nel core perché deve farlo anche con il
 * plugin spento; su un'installazione nuova quelle colonne non ci sono.
 */
return new class extends Migration
{
    private const CUSTOMER_COLUMNS = ['danea_code', 'danea_internal_id', 'danea_extra1', 'has_connectivity_services', 'danea_synced_at', 'danea_excluded_at'];

    private const SITE_COLUMNS = ['danea_site_key', 'danea_destination_id', 'danea_data', 'danea_synced_at', 'danea_excluded_at'];

    public function up(): void
    {
        $customerColumns = $this->existing('customers', self::CUSTOMER_COLUMNS);
        $siteColumns = $this->existing('customer_sites', self::SITE_COLUMNS);

        // Senza transazione: su MySQL le modifiche alle tabelle non si annullano.
        // La copia si può ripetere, e le colonne si tolgono solo a copia finita.
        if (in_array('danea_code', $customerColumns, true)) {
            DB::table('customers')->select(['id', ...$customerColumns])->whereNotNull('danea_code')->orderBy('id')
                ->chunkById(500, fn ($customers) => DB::table('external_identifiers')->insertOrIgnore(
                    $customers->map(fn (object $customer): array => $this->link(Customer::class, $customer->id, $customer->danea_code, $customer, [
                        'internal_id' => $customer->danea_internal_id ?? null,
                        'extra1' => $customer->danea_extra1 ?? null,
                        'connectivity' => (bool) ($customer->has_connectivity_services ?? false),
                    ]))->all(),
                ));
            $this->assertCopied('customers', 'danea_code', Customer::class);
        }

        if (in_array('danea_site_key', $siteColumns, true)) {
            DB::table('customer_sites')->select(['id', 'customer_id', ...$siteColumns])->whereNotNull('danea_site_key')->orderBy('id')
                ->chunkById(500, fn ($sites) => DB::table('external_identifiers')->insertOrIgnore(
                    $sites->map(fn (object $site): array => $this->link(CustomerSite::class, $site->id, "{$site->customer_id}:{$site->danea_site_key}", $site, [
                        'destination_id' => $site->danea_destination_id ?? null,
                        'fields' => json_decode((string) ($site->danea_data ?? ''), true),
                    ]))->all(),
                ));
            $this->assertCopied('customer_sites', 'danea_site_key', CustomerSite::class);
        }

        $this->dropColumns('customers', $customerColumns);

        // MySQL usa l'indice unico anche per la chiave esterna su customer_id:
        // senza un altro indice su quella colonna rifiuta di toglierlo.
        if (in_array('danea_site_key', $siteColumns, true) && ! Schema::hasIndex('customer_sites', ['customer_id'])) {
            Schema::table('customer_sites', fn (Blueprint $table) => $table->index('customer_id'));
        }
        $this->dropColumns('customer_sites', $siteColumns);
    }

    public function down(): void
    {
        // I codici restano in external_identifiers, dove li legge il plugin: rimettere
        // le colonne nel core non serve a nessuna versione del codice attuale.
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function existing(string $table, array $columns): array
    {
        return array_values(array_filter($columns, fn (string $column): bool => Schema::hasColumn($table, $column)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function link(string $type, int $id, string $externalId, object $row, array $data): array
    {
        return [
            'provider' => 'danea',
            'entity_type' => $type,
            'entity_id' => $id,
            'external_code' => $externalId,
            'data' => json_encode($data),
            'synced_at' => $row->danea_synced_at ?? null,
            'removed_at' => $row->danea_excluded_at ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /** Se anche un solo codice non è stato copiato ci si ferma prima di togliere le colonne. */
    private function assertCopied(string $table, string $column, string $type): void
    {
        $missing = DB::table($table)->whereNotNull($column)->whereNotIn('id', DB::table('external_identifiers')->select('entity_id')
            ->where('provider', 'danea')->where('entity_type', $type))->pluck('id');

        if ($missing->isNotEmpty()) {
            throw new RuntimeException("Codici Danea doppi in {$table}, record ".$missing->take(20)->implode(', ').'. Correggili e rilancia la migrazione: nessun dato è stato tolto.');
        }
    }

    /** @param list<string> $columns */
    private function dropColumns(string $table, array $columns): void
    {
        if ($columns === []) {
            return;
        }

        $indexes = collect(Schema::getIndexes($table))->filter(fn (array $index): bool => array_intersect($index['columns'], $columns) !== []);
        Schema::table($table, function (Blueprint $blueprint) use ($indexes, $columns): void {
            foreach ($indexes as $index) {
                $index['unique'] ? $blueprint->dropUnique($index['name']) : $blueprint->dropIndex($index['name']);
            }
            $blueprint->dropColumn($columns);
        });
    }
};
