<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * 🔴 PROMEMORIA: questo comando è solo per la fase di sviluppo/demo.
 * Lanciato per l'ultima volta prima di mandare il sito per davvero (vedi
 * Passo 10 di DEPLOYMENT_DEBIAN.md), questo file può essere ELIMINATO -
 * ha esaurito il suo scopo, non serve più.
 */
class PurgeDemoData extends Command
{
    /**
     * php artisan demo:purge          -> chiede conferma
     * php artisan demo:purge --force  -> nessuna conferma (utile in script)
     */
    protected $signature = 'demo:purge {--force : Salta la richiesta di conferma}';

    protected $description = 'Elimina tutti i clienti, sedi, servizi, IP, apparati, ordini di lavoro e rapporti (dati finti da seeder) mantenendo intatti utenti e struttura del database.';

    /**
     * Ordine di svuotamento: prima le tabelle "figlie" (quelle con una
     * foreign key verso un'altra), poi le "genitrici" - anche se qui non è
     * strettamente necessario perché disabilitiamo i controlli FK, tenerlo
     * ordinato rende il comando più facile da capire e da estendere.
     */
    private const TABLES = [
        'provisioning_status_histories',
        'site_assignments',
        'ip_assignments',
        'ip_addresses',
        'ip_subnets',
        'ip_blocks',
        'asset_assignments',
        'assets',
        'asset_profiles',
        'intervention_reports',
        'documents',
        'work_orders',
        'external_identifiers',
        'customer_sites',
        'customers',
    ];

    public function handle(): int
    {
        $this->warn('Questo comando cancella TUTTI i clienti, sedi, servizi, IP, apparati, ordini');
        $this->warn('di lavoro e rapporti tecnici presenti nel database - non solo quelli finti:');
        $this->warn('non esiste un modo per distinguere un cliente "vero" da uno generato dal seeder.');
        $this->newLine();
        $this->line('Utenti (login) e schema del database NON vengono toccati.');

        if (! $this->option('force') && ! $this->confirm('Vuoi continuare?', false)) {
            $this->info('Operazione annullata, nessun dato è stato toccato.');

            return self::SUCCESS;
        }

        // Disattiva temporaneamente il controllo delle foreign key, così
        // possiamo svuotare le tabelle senza preoccuparci dell'ordine esatto
        // (utile soprattutto per customer_sites, che ha una FK verso se
        // stessa tramite parent_id).
        Schema::disableForeignKeyConstraints();

        // Le tabelle di un plugin mai attivato non esistono.
        foreach (array_filter(self::TABLES, Schema::hasTable(...)) as $table) {
            DB::table($table)->truncate();
            $this->line("  Svuotata: {$table}");
        }

        Schema::enableForeignKeyConstraints();

        // I file generati restano su disco anche se la riga nel database
        // sparisce: li rimuoviamo per non lasciare file orfani ("reports/"
        // sono i PDF dei rapporti di intervento tecnico).
        Storage::disk('local')->deleteDirectory('reports');

        $this->newLine();
        $this->info('Fatto: il database è vuoto e pronto per l\'uso reale.');

        return self::SUCCESS;
    }
}
