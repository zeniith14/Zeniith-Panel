<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Coordinate bancarie del cliente (IBAN, banca d'appoggio) sono dati
     * personali sensibili come il token Zabbix già cifrato altrove in
     * questo progetto — non ha senso lasciarle in chiaro solo perché
     * arrivano da Danea invece che da un form del gestionale. Il cast
     * 'encrypted' (aggiunto sul model) produce testo cifrato molto più
     * lungo dell'originale (base64 + overhead): va da VARCHAR(255) a TEXT
     * per non rischiare un troncamento.
     *
     * Niente Schema::table()->change() qui: richiederebbe doctrine/dbal,
     * non installato in questo progetto (e non è da aggiungere senza
     * approvazione solo per una modifica di colonna). ALTER diretto via
     * DB::statement() invece — su SQLite (usato dai test) è un no-op
     * innocuo: SQLite usa "type affinity", non applica mai un limite di
     * lunghezza rigido su una colonna dichiarata VARCHAR, quindi non c'è
     * nessun troncamento da correggere lì.
     *
     * Non tocca "default_company_bank" (la banca DELLA ZENIITH stessa,
     * ripetuta identica su ogni cliente, non un dato personale del
     * cliente) — solo "default_bank_details" (le coordinate del cliente).
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE danea_customer_profiles ALTER COLUMN default_bank_details TYPE TEXT');
        } elseif ($driver !== 'sqlite') {
            DB::statement('ALTER TABLE danea_customer_profiles MODIFY default_bank_details TEXT NULL');
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE danea_customer_profiles ALTER COLUMN default_bank_details TYPE VARCHAR(255)');
        } elseif ($driver !== 'sqlite') {
            DB::statement('ALTER TABLE danea_customer_profiles MODIFY default_bank_details VARCHAR(255) NULL');
        }
    }
};
