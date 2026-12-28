<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE documents MODIFY type ENUM('intervention_report','contract','invoice','quote','purchase_order','network_diagram','other') NOT NULL DEFAULT 'other'");
        } elseif (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE documents DROP CONSTRAINT IF EXISTS documents_type_check');
            DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_type_check CHECK (type IN ('intervention_report','contract','invoice','quote','purchase_order','network_diagram','other'))");
        }

        // Ogni passo e' protetto da un controllo di esistenza: su MySQL le
        // DDL non sono transazionali, quindi un fallimento a meta' file (vedi
        // sotto) lascia alcuni pezzi gia' applicati - senza questi controlli
        // un rerun fallirebbe subito su "colonna/tabella gia' esistente".
        if (! Schema::hasColumn('documents', 'customer_site_id')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->foreignId('customer_site_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('documents', 'source_document_id')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->foreignId('source_document_id')->nullable()->after('document_template_id')->constrained('documents')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('document_placeholders', 'calc_formula')) {
            Schema::table('document_placeholders', function (Blueprint $table) {
                $table->string('calc_formula')->nullable()->after('default_value');
            });
        }

        if (! Schema::hasTable('contract_sections')) {
            Schema::create('contract_sections', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('slug')->unique();
                $table->longText('body');
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('contract_section_document_template')) {
            Schema::create('contract_section_document_template', function (Blueprint $table) {
                $table->id();
                $table->foreignId('document_template_id')->constrained()->cascadeOnDelete();
                $table->foreignId('contract_section_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                // Nome esplicito e corto: quello che Laravel genera di default
                // supera il limite di 64 caratteri di MySQL per un identificatore.
                $table->unique(['document_template_id', 'contract_section_id'], 'section_template_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_section_document_template');
        Schema::dropIfExists('contract_sections');

        if (Schema::hasColumn('document_placeholders', 'calc_formula')) {
            Schema::table('document_placeholders', function (Blueprint $table) {
                $table->dropColumn('calc_formula');
            });
        }

        if (Schema::hasColumn('documents', 'source_document_id')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->dropConstrainedForeignId('source_document_id');
            });
        }

        if (Schema::hasColumn('documents', 'customer_site_id')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->dropConstrainedForeignId('customer_site_id');
            });
        }
    }
};
