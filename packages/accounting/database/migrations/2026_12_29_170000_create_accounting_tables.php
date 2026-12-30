<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('type', 20);
            $table->string('role', 30)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('accounting_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('journal', 20);
            $table->date('entry_date');
            $table->string('description', 255);
            $table->string('partner', 200)->nullable();
            $table->string('source_key', 80)->nullable()->unique();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('accounting_entries')->restrictOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['entry_date', 'journal']);
        });
        Schema::create('accounting_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entry_id')->constrained('accounting_entries')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('accounting_bills', function (Blueprint $table): void {
            $table->id();
            $table->string('supplier', 200);
            $table->string('number', 60);
            $table->date('bill_date');
            $table->date('due_date')->nullable();
            $table->decimal('net', 14, 2);
            $table->decimal('tax', 14, 2);
            $table->foreignId('account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('entry_id')->constrained('accounting_entries')->restrictOnDelete();
            $table->foreignId('payment_entry_id')->nullable()->constrained('accounting_entries')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['supplier', 'number', 'bill_date']);
        });
        Schema::create('accounting_locks', function (Blueprint $table): void {
            $table->id();
            $table->date('locked_until');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Piano dei conti di partenza, modificabile. I conti con un ruolo servono alle registrazioni automatiche.
        $now = now();
        DB::table('accounting_accounts')->insert(array_map(fn (array $row): array => [
            'code' => $row[0], 'name' => $row[1], 'type' => $row[2], 'role' => $row[3], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], [
            ['1010', 'Cassa', 'asset', 'cash'],
            ['1020', 'Banca', 'asset', 'bank'],
            ['1100', 'Crediti verso clienti', 'asset', 'receivable'],
            ['1200', 'IVA a credito', 'asset', 'vat_in'],
            ['1500', 'Attrezzature', 'asset', null],
            ['2000', 'Debiti verso fornitori', 'liability', 'payable'],
            ['2100', 'IVA a debito', 'liability', 'vat_out'],
            ['2200', 'Debiti verso dipendenti', 'liability', null],
            ['2300', 'Debiti tributari', 'liability', null],
            ['3000', 'Capitale', 'equity', null],
            ['3100', 'Utili e perdite a nuovo', 'equity', null],
            ['4000', 'Ricavi', 'income', 'revenue'],
            ['4100', 'Altri ricavi', 'income', null],
            ['5000', 'Acquisti di merci', 'expense', 'purchases'],
            ['5100', 'Servizi', 'expense', null],
            ['5200', 'Affitti', 'expense', null],
            ['5300', 'Personale', 'expense', null],
            ['5400', 'Utenze', 'expense', null],
            ['5900', 'Altri costi', 'expense', null],
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_locks');
        Schema::dropIfExists('accounting_bills');
        Schema::dropIfExists('accounting_lines');
        Schema::dropIfExists('accounting_entries');
        Schema::dropIfExists('accounting_accounts');
    }
};
