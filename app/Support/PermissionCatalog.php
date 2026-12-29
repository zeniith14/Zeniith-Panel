<?php

namespace App\Support;

use App\Support\Plugins\Plugin;
use App\Support\Plugins\PluginRepository;

/**
 * Elenco centrale di tutti i moduli/pagine dell'app e delle azioni possibili
 * su ognuno (vedere/creare/modificare/eliminare) - solo quelle che
 * corrispondono a funzionalità realmente esistenti nel gestionale, non
 * caselle decorative.
 *
 * Ogni permesso spatie/laravel-permission viene chiamato "{modulo}.{azione}"
 * (es. "clients.create"). Usato sia dal seeder (PermissionSeeder) sia dalla
 * UI di creazione/modifica di una "azione" (ruolo) in Gestione utenti, così
 * i due posti non possono mai andare fuori sincrono. Qui ci sono solo i
 * moduli del core: quelli dei plugin stanno nei rispettivi plugin.json.
 */
class PermissionCatalog
{
    /**
     * @return array<string, array{label: string, actions: array<string, string>}>
     */
    public static function modules(): array
    {
        return [
            'clients' => [
                'label' => 'Clienti',
                'actions' => ['view' => 'Vedere', 'create' => 'Creare', 'edit' => 'Modificare', 'notes' => 'Scrivere note e gestire le attività'],
            ],
            'work_orders' => [
                'label' => 'Ordini di lavoro',
                // Volutamente 4 azioni distinte invece di un generico "modificare":
                // "assegnare" (creare/riassegnare tecnico, data, sede) è una
                // decisione da PM/coordinatore, "spostare" (pianificato/in
                // corso/annullato) è operativo, "completare" è la conferma che il
                // lavoro è davvero finito - tre ruoli diversi possono avere
                // esattamente una di queste senza le altre due (es. un PM che
                // assegna interventi ma non li segna mai completato lui stesso).
                'actions' => [
                    'view' => 'Vedere',
                    'assign' => 'Creare e assegnare (tecnico, data, sede)',
                    'move_status' => 'Spostare tra pianificato/in corso/annullato',
                    'complete' => 'Segnare come completato',
                    'delete' => 'Eliminare',
                ],
            ],
            'intervention_reports' => [
                'label' => 'Rapporti di intervento',
                'actions' => ['create' => 'Compilare'],
            ],
            'assets' => [
                'label' => 'Apparati (magazzino)',
                'actions' => ['view' => 'Vedere'],
            ],
            'diagnostics' => [
                'label' => 'Diagnostica di rete',
                'actions' => ['view' => 'Vedere'],
            ],
            'monitoring_reports' => [
                'label' => 'Monitoraggio, sicurezza e report cliente',
                'actions' => [
                    'view' => 'Vedere report e dati di monitoraggio',
                    // "Preparare", non più "Modificare": il Business
                    // Insight è generato interamente dal motore, nessuna
                    // modifica manuale del contenuto (separazione
                    // dall'Editor Documentale, 10/09/2026).
                    'edit' => 'Preparare i report',
                    'approve' => 'Approvare i report',
                    'send' => 'Inviare i report',
                    'delete' => 'Eliminare o rigenerare i report',
                ],
            ],
            'alerts' => [
                'label' => 'Alert cliente',
                'actions' => [
                    'view' => 'Vedere gli alert',
                    'create_work_order' => 'Trasformare alert in attività',
                ],
            ],
            'map' => [
                'label' => 'Mappa clienti',
                'actions' => ['view' => 'Vedere'],
            ],
            'site_positions' => [
                'label' => 'Impostazioni: posizioni sedi',
                'actions' => ['view' => 'Vedere', 'edit' => 'Modificare'],
            ],
            'documents' => [
                'label' => 'Documenti',
                'actions' => ['view' => 'Vedere', 'create' => 'Creare e caricare', 'void' => 'Annullare una versione', 'templates_manage' => 'Gestire i modelli', 'organize' => 'Cartelle, tag e collegamenti', 'share' => 'Condividere con un link'],
            ],
            'catalog' => [
                'label' => 'Catalogo prodotti e servizi',
                'actions' => ['view' => 'Vedere', 'create' => 'Creare', 'edit' => 'Modificare', 'delete' => 'Eliminare'],
            ],
            'tax_rates' => [
                'label' => 'Impostazioni: aliquote IVA',
                'actions' => ['edit' => 'Vedere e modificare'],
            ],
            'sequences' => [
                'label' => 'Impostazioni: numerazioni',
                'actions' => ['edit' => 'Vedere e modificare'],
            ],
            ...self::pluginModules(),
        ];
    }

    /**
     * I moduli dei plugin attivi, dichiarati in ogni plugin.json.
     *
     * @return array<string, array{label: string, actions: array<string, string>}>
     */
    private static function pluginModules(): array
    {
        return app(PluginRepository::class)->enabled()
            ->flatMap(fn (Plugin $plugin): array => $plugin->permissions)
            ->all();
    }

    /**
     * Tutti i nomi di permesso "modulo.azione" in un unico elenco piatto,
     * nell'ordine in cui vanno creati da PermissionSeeder.
     *
     * @return array<int, string>
     */
    public static function allPermissionNames(): array
    {
        $names = [];

        foreach (self::modules() as $module => $config) {
            foreach (array_keys($config['actions']) as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return $names;
    }
}
