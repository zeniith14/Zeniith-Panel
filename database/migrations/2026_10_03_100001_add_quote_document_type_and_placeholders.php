<?php

use App\Support\Documents\DefaultDocumentPlaceholders;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_TYPES = "'intervention_report','contract','invoice','other'";

    private const NEW_TYPES = "'intervention_report','contract','invoice','quote','other'";

    public function up(): void
    {
        // Su MySQL "type" e' un vero ENUM a livello di colonna. Su SQLite
        // (dev/test) Laravel genera un semplice varchar senza CHECK, quindi
        // non serve alcuna modifica li'.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE documents MODIFY type ENUM('.self::NEW_TYPES.") NOT NULL DEFAULT 'other'");
        } elseif (DB::getDriverName() === 'pgsql') {
            // Laravel traduce ->enum() in un CHECK su Postgres (non esiste un
            // tipo ENUM nativo come in MySQL), nominato di default
            // "<tabella>_<colonna>_check" - va ricreato per allargare la
            // lista di valori ammessi.
            DB::statement('ALTER TABLE documents DROP CONSTRAINT IF EXISTS documents_type_check');
            DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_type_check CHECK (type IN (".self::NEW_TYPES.'))');
        }

        DefaultDocumentPlaceholders::sync();
        DefaultDocumentPlaceholders::ensureDefaultQuoteTemplate();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE documents MODIFY type ENUM('.self::OLD_TYPES.") NOT NULL DEFAULT 'other'");
        } elseif (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE documents DROP CONSTRAINT IF EXISTS documents_type_check');
            DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_type_check CHECK (type IN (".self::OLD_TYPES.'))');
        }
    }
};
